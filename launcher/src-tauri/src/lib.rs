//! Drive Central Desktop - launcher.
//!
//! Não duplica o gerenciador de arquivos: apenas inicia/para os serviços
//! Docker, verifica a saúde e abre o navegador em http://127.0.0.1:8080.

mod docker;
mod sanitize;
mod secrets;

use docker::{ComposeAction, ContainerState, Docker, APP_PORT, APP_URL, OAUTH_PORT};
use serde::Serialize;
use std::path::PathBuf;
use std::time::{Duration, Instant, SystemTime, UNIX_EPOCH};
use tauri::path::BaseDirectory;
use tauri::{AppHandle, Emitter, Manager};
use tauri_plugin_opener::OpenerExt;

const MIN_FREE_BYTES: u64 = 2 * 1024 * 1024 * 1024;
const DOCKER_INSTALL_URL: &str = "https://docs.docker.com/desktop/setup/install/windows-install/";

#[derive(Serialize, Clone)]
struct Status {
    state: &'static str,
    message: String,
    docker_installed: bool,
    engine_running: bool,
    app_ready: bool,
    containers: Vec<ContainerState>,
    launcher_version: String,
    app_version: String,
    data_dir: String,
}

#[derive(Serialize, Clone)]
struct Failure {
    code: &'static str,
    message: String,
}

fn fail(code: &'static str, message: impl Into<String>) -> Failure {
    Failure { code, message: message.into() }
}

fn home_dir() -> Result<PathBuf, Failure> {
    std::env::var_os("LOCALAPPDATA")
        .map(|p| PathBuf::from(p).join("DriveCentral"))
        .ok_or_else(|| fail("no_localappdata", "Pasta %LOCALAPPDATA% não encontrada."))
}

fn context(app: &AppHandle) -> Result<Docker, Failure> {
    let exe = docker::find_docker().ok_or_else(|| {
        fail(
            "docker_missing",
            format!("O Docker Desktop não está instalado. Instale pelo site oficial ({DOCKER_INSTALL_URL}) e abra o Drive Central de novo."),
        )
    })?;

    let resources = app
        .path()
        .resolve("resources", BaseDirectory::Resource)
        .map_err(|_| fail("resources_missing", "Arquivos de instalação não encontrados. Reinstale o Drive Central."))?;

    Ok(Docker {
        exe,
        resources,
        home: home_dir()?,
        version: app.package_info().version.to_string(),
    })
}

fn password(ctx: &Docker) -> Result<String, Failure> {
    secrets::rclone_config_password(&ctx.home.join("secrets")).map_err(|m| fail("secret", m))
}

fn progress(app: &AppHandle, message: &str) {
    let _ = app.emit("launcher://progress", message.to_string());
}

fn status_of(ctx: &Docker, pass: &str, launcher_version: String) -> Status {
    let engine = ctx.engine_running();
    let containers = if engine { ctx.containers(pass) } else { vec![] };
    let ready = engine && docker::app_ready();

    let running = containers.iter().filter(|c| c.state == "running").count();
    let crashed = containers
        .iter()
        .any(|c| c.service != "init" && c.state == "exited" && c.exit_code != 0)
        || containers.iter().any(|c| c.state == "restarting");

    let (state, message) = if !engine {
        ("engine_stopped", "O Docker Desktop não está em execução.".to_string())
    } else if ready {
        ("running", "Drive Central em execução.".to_string())
    } else if crashed {
        ("error", "Um dos serviços parou com erro. Use Diagnóstico para ver detalhes.".to_string())
    } else if running > 0 {
        ("starting", "Serviços iniciando…".to_string())
    } else {
        ("stopped", "Drive Central parado.".to_string())
    };

    Status {
        state,
        message,
        docker_installed: true,
        engine_running: engine,
        app_ready: ready,
        containers,
        launcher_version: launcher_version.clone(),
        app_version: ctx.version.clone(),
        data_dir: ctx.home.to_string_lossy().to_string(),
    }
}

#[tauri::command]
async fn status(app: AppHandle) -> Result<Status, Failure> {
    tauri::async_runtime::spawn_blocking(move || {
        let launcher_version = app.package_info().version.to_string();
        let ctx = match context(&app) {
            Ok(ctx) => ctx,
            Err(f) if f.code == "docker_missing" => {
                return Ok(Status {
                    state: "docker_missing",
                    message: f.message,
                    docker_installed: false,
                    engine_running: false,
                    app_ready: false,
                    containers: vec![],
                    launcher_version: launcher_version.clone(),
                    app_version: launcher_version,
                    data_dir: home_dir().map(|p| p.to_string_lossy().to_string()).unwrap_or_default(),
                })
            }
            Err(f) => return Err(f),
        };
        let pass = password(&ctx)?;
        Ok(status_of(&ctx, &pass, launcher_version))
    })
    .await
    .map_err(|_| fail("internal", "Erro interno do launcher."))?
}

fn wait_for_engine(app: &AppHandle, ctx: &Docker) -> Result<(), Failure> {
    if ctx.engine_running() {
        return Ok(());
    }

    let Some(desktop) = docker::docker_desktop_exe() else {
        return Err(fail("engine_stopped", "O Docker Engine não está respondendo. Abra o Docker Desktop e tente de novo."));
    };

    progress(app, "Abrindo o Docker Desktop…");
    let _ = std::process::Command::new(desktop).spawn();

    let deadline = Instant::now() + Duration::from_secs(180);
    while Instant::now() < deadline {
        std::thread::sleep(Duration::from_secs(3));
        if ctx.engine_running() {
            return Ok(());
        }
        progress(app, "Aguardando o Docker Desktop ficar pronto (isso pode levar 1-2 minutos)…");
    }

    Err(fail(
        "engine_stopped",
        "O Docker Desktop não ficou pronto a tempo. Verifique se ele abriu sem erros (e se aceitou os termos na primeira execução) e tente de novo.",
    ))
}

fn do_start(app: &AppHandle) -> Result<(), Failure> {
    progress(app, "Verificando o Docker Desktop…");
    let ctx = context(app)?;

    wait_for_engine(app, &ctx)?;

    if ctx.compose_version().is_none() {
        return Err(fail("compose_missing", "O Docker Compose não está disponível. Atualize o Docker Desktop."));
    }

    for dir in ["data/app", "data/rclone", "data/redis", "data/secrets", "backups", "logs", "secrets"] {
        std::fs::create_dir_all(ctx.home.join(dir))
            .map_err(|e| fail("data_dir", format!("Não foi possível criar a pasta de dados: {e}")))?;
    }

    if let Some(free) = docker::free_space(&ctx.home) {
        if free < MIN_FREE_BYTES {
            return Err(fail(
                "disk_full",
                format!("Pouco espaço em disco ({:.1} GB livres). Libere pelo menos 2 GB.", free as f64 / 1_073_741_824.0),
            ));
        }
    }

    let pass = password(&ctx)?;
    let containers = ctx.containers(&pass);
    let ours_running = |svc: &str| containers.iter().any(|c| c.service == svc && c.state == "running");

    if !docker::port_free(APP_PORT) && !ours_running("web") {
        return Err(fail(
            "port_busy",
            "A porta 8080 está em uso por outro programa. Feche o programa que usa a porta 8080 (ou reinicie o computador) e tente de novo.",
        ));
    }
    if !docker::port_free(OAUTH_PORT) && !ours_running("oauth") {
        return Err(fail(
            "port_busy",
            "A porta 53682 (usada para autorizar contas Google) está em uso por outro programa, por exemplo outro Rclone aberto.",
        ));
    }

    if !ctx.images_present() {
        progress(app, "Primeira execução: carregando as imagens do Drive Central (alguns minutos)…");
        ctx.load_images().map_err(|m| fail("images", m))?;
    }

    progress(app, "Iniciando serviços (na primeira vez o MySQL e o Redis são baixados)…");
    let out = ctx
        .compose(ComposeAction::Up, &pass)
        .map_err(|e| fail("compose_up", format!("Falha ao executar o Docker Compose: {e}")))?;

    if !out.status.success() {
        let detail = sanitize::clean(&String::from_utf8_lossy(&out.stderr));
        let last = detail.lines().filter(|l| !l.trim().is_empty()).last().unwrap_or("").to_string();
        return Err(fail("compose_up", format!("Os serviços não iniciaram. {last}")));
    }

    let deadline = Instant::now() + Duration::from_secs(300);
    while Instant::now() < deadline {
        if docker::app_ready() {
            return Ok(());
        }
        let states = ctx.containers(&pass);
        let summary: Vec<String> = states
            .iter()
            .filter(|c| c.service != "init")
            .map(|c| format!("{} {}", c.service, if c.health.is_empty() { &c.state } else { &c.health }))
            .collect();
        progress(app, &format!("Aguardando o Drive Central ficar pronto… ({})", summary.join(", ")));
        std::thread::sleep(Duration::from_secs(2));
    }

    Err(fail("timeout", "O Drive Central demorou demais para iniciar. Use Diagnóstico para ver os detalhes."))
}

#[tauri::command]
async fn start(app: AppHandle) -> Result<(), Failure> {
    let handle = app.clone();
    tauri::async_runtime::spawn_blocking(move || do_start(&handle))
        .await
        .map_err(|_| fail("internal", "Erro interno do launcher."))??;

    progress(&app, "Pronto! Abrindo o navegador…");
    let _ = app.opener().open_url(APP_URL, None::<&str>);
    Ok(())
}

#[tauri::command]
async fn stop(app: AppHandle) -> Result<(), Failure> {
    tauri::async_runtime::spawn_blocking(move || {
        progress(&app, "Parando os serviços (seus dados são preservados)…");
        let ctx = context(&app)?;
        let pass = password(&ctx)?;
        // `stop` apenas pausa os containers: volumes e dados ficam intactos.
        let out = ctx
            .compose(ComposeAction::Stop, &pass)
            .map_err(|e| fail("compose_stop", e.to_string()))?;
        if out.status.success() {
            Ok(())
        } else {
            Err(fail("compose_stop", "Não foi possível parar os serviços. Tente novamente."))
        }
    })
    .await
    .map_err(|_| fail("internal", "Erro interno do launcher."))?
}

#[tauri::command]
fn open_app(app: AppHandle) -> Result<(), Failure> {
    // URL fixa: o launcher nunca abre endereços arbitrários.
    app.opener().open_url(APP_URL, None::<&str>).map_err(|_| fail("open", "Não foi possível abrir o navegador."))
}

#[tauri::command]
fn open_data_dir(app: AppHandle) -> Result<(), Failure> {
    let home = home_dir()?;
    std::fs::create_dir_all(&home).map_err(|e| fail("data_dir", e.to_string()))?;
    app.opener()
        .open_path(home.to_string_lossy(), None::<&str>)
        .map_err(|_| fail("open", "Não foi possível abrir a pasta de dados."))
}

#[tauri::command]
fn open_docker_download(app: AppHandle) -> Result<(), Failure> {
    app.opener().open_url(DOCKER_INSTALL_URL, None::<&str>).map_err(|_| fail("open", "Não foi possível abrir o navegador."))
}

#[tauri::command]
async fn backup(app: AppHandle) -> Result<String, Failure> {
    tauri::async_runtime::spawn_blocking(move || {
        let ctx = context(&app)?;
        let pass = password(&ctx)?;
        let out = ctx.compose(ComposeAction::Backup, &pass).map_err(|e| fail("backup", e.to_string()))?;
        if out.status.success() {
            Ok(format!("Backup salvo em {}", ctx.home.join("backups").display()))
        } else {
            Err(fail("backup", "O backup falhou. O Drive Central precisa estar em execução."))
        }
    })
    .await
    .map_err(|_| fail("internal", "Erro interno do launcher."))?
}

/// Relatório sanitizado (sem tokens, senhas ou chaves) salvo em logs\.
#[tauri::command]
async fn diagnostics(app: AppHandle) -> Result<String, Failure> {
    tauri::async_runtime::spawn_blocking(move || {
        let mut report = String::new();
        let launcher_version = app.package_info().version.to_string();
        report.push_str(&format!("Drive Central launcher {launcher_version}\n"));
        report.push_str(&format!("Sistema: {} {}\n", std::env::consts::OS, std::env::consts::ARCH));

        let ctx = match context(&app) {
            Ok(ctx) => ctx,
            Err(f) => {
                report.push_str(&format!("\n[ERRO] {}\n", f.message));
                return Ok(report);
            }
        };

        report.push_str(&format!("Docker: {}\n", ctx.exe.display()));
        if let Ok(o) = ctx.raw(&["version", "--format", "cliente {{.Client.Version}} / engine {{.Server.Version}}"]) {
            report.push_str(&format!("Versões Docker: {}\n", String::from_utf8_lossy(&o.stdout).trim()));
        }
        report.push_str(&format!("Docker Compose: {}\n", ctx.compose_version().unwrap_or_else(|| "indisponível".into())));
        report.push_str(&format!("Engine em execução: {}\n", ctx.engine_running()));
        report.push_str(&format!("Pasta de dados: {}\n", ctx.home.display()));
        if let Some(free) = docker::free_space(&ctx.home) {
            report.push_str(&format!("Espaço livre: {:.1} GB\n", free as f64 / 1_073_741_824.0));
        }
        report.push_str(&format!("Porta 8080 livre: {}\n", docker::port_free(APP_PORT)));
        report.push_str(&format!("Porta 53682 livre: {}\n", docker::port_free(OAUTH_PORT)));
        report.push_str(&format!("Imagens {} presentes: {}\n", ctx.version, ctx.images_present()));
        report.push_str(&format!("Aplicação pronta (/health/ready): {}\n", docker::app_ready()));

        if let Ok(pass) = password(&ctx) {
            report.push_str("\n== Serviços ==\n");
            for c in ctx.containers(&pass) {
                report.push_str(&format!("{:<10} {:<10} {:<10} saída={}\n", c.service, c.state, c.health, c.exit_code));
            }
            if let Ok(out) = ctx.compose(ComposeAction::Logs, &pass) {
                report.push_str("\n== Últimas linhas de log (sanitizadas) ==\n");
                report.push_str(&String::from_utf8_lossy(&out.stdout));
            }
        } else {
            report.push_str("\n[ERRO] Segredo local protegido indisponível.\n");
        }

        let report = sanitize::clean(&report);
        let stamp = SystemTime::now().duration_since(UNIX_EPOCH).map(|d| d.as_secs()).unwrap_or(0);
        let file = ctx.home.join("logs").join(format!("diagnostico-{stamp}.txt"));
        let _ = std::fs::create_dir_all(ctx.home.join("logs"));
        let _ = std::fs::write(&file, &report);

        Ok(format!("{report}\n\nRelatório salvo em: {}", file.display()))
    })
    .await
    .map_err(|_| fail("internal", "Erro interno do launcher."))?
}

#[cfg_attr(mobile, tauri::mobile_entry_point)]
pub fn run() {
    tauri::Builder::default()
        .plugin(tauri_plugin_opener::init())
        .invoke_handler(tauri::generate_handler![
            status,
            start,
            stop,
            open_app,
            open_data_dir,
            open_docker_download,
            backup,
            diagnostics
        ])
        .run(tauri::generate_context!())
        .expect("erro ao iniciar o launcher do Drive Central");
}
