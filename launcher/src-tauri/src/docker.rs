//! Controle do Docker Compose com allowlist de ações.
//!
//! - Sempre executável + argumentos separados (nunca `cmd.exe /c` ou shell).
//! - Projeto, diretório e arquivo Compose fixos.
//! - Somente: up -d, stop, ps, logs (limitado), version e backup.
//! - Nunca `down -v`, remoção de volumes ou `system prune`.

use serde::Serialize;
use std::io::{Read, Write};
use std::net::{SocketAddr, TcpListener, TcpStream};
use std::path::{Path, PathBuf};
use std::process::{Command, Output, Stdio};
use std::time::Duration;

#[cfg(windows)]
use std::os::windows::process::CommandExt;

#[cfg(windows)]
const CREATE_NO_WINDOW: u32 = 0x0800_0000;

pub const PROJECT: &str = "drivecentral";
pub const APP_URL: &str = "http://127.0.0.1:8080";
pub const APP_PORT: u16 = 8080;
pub const OAUTH_PORT: u16 = 53682;

pub enum ComposeAction {
    Up,
    Stop,
    Ps,
    Logs,
    Backup,
}

#[derive(Clone)]
pub struct Docker {
    pub exe: PathBuf,
    pub resources: PathBuf,
    pub home: PathBuf,
    pub version: String,
}

#[derive(Serialize, Clone, Debug)]
pub struct ContainerState {
    pub service: String,
    pub state: String,
    pub health: String,
    pub exit_code: i64,
}

impl Docker {
    pub fn compose_file(&self) -> PathBuf {
        self.resources.join("compose.yaml")
    }

    fn command(&self) -> Command {
        let mut cmd = Command::new(&self.exe);
        cmd.env("DC_HOME", &self.home)
            .env("DC_VERSION", &self.version)
            .stdin(Stdio::null())
            .stdout(Stdio::piped())
            .stderr(Stdio::piped());
        #[cfg(windows)]
        cmd.creation_flags(CREATE_NO_WINDOW);
        cmd
    }

    pub fn raw(&self, args: &[&str]) -> std::io::Result<Output> {
        self.command().args(args).output()
    }

    pub fn compose(&self, action: ComposeAction, rclone_pass: &str) -> std::io::Result<Output> {
        let resources = self.resources.to_string_lossy().to_string();
        let file = self.compose_file().to_string_lossy().to_string();

        let mut args: Vec<String> = vec![
            "compose".into(),
            "--project-name".into(),
            PROJECT.into(),
            "--project-directory".into(),
            resources,
            "-f".into(),
            file,
        ];

        let tail: &[&str] = match action {
            ComposeAction::Up => &["up", "-d"],
            ComposeAction::Stop => &["stop"],
            ComposeAction::Ps => &["ps", "--all", "--format", "json"],
            ComposeAction::Logs => &["logs", "--tail", "200", "--no-color", "--timestamps"],
            ComposeAction::Backup => &["exec", "-T", "app", "dc-artisan", "drivecentral:backup"],
        };
        args.extend(tail.iter().map(|s| s.to_string()));

        self.command()
            // A senha só existe no ambiente deste processo filho.
            .env("DC_RCLONE_CONFIG_PASS", rclone_pass)
            .args(&args)
            .output()
    }

    pub fn engine_running(&self) -> bool {
        self.raw(&["info", "--format", "{{.ServerVersion}}"])
            .map(|o| o.status.success() && !o.stdout.is_empty())
            .unwrap_or(false)
    }

    pub fn compose_version(&self) -> Option<String> {
        let out = self.raw(&["compose", "version", "--short"]).ok()?;
        out.status.success().then(|| String::from_utf8_lossy(&out.stdout).trim().to_string())
    }

    pub fn images_present(&self) -> bool {
        let app = format!("drivecentral/app:{}", self.version);
        let web = format!("drivecentral/web:{}", self.version);
        self.raw(&["image", "inspect", "--format", "{{.Id}}", &app, &web])
            .map(|o| o.status.success())
            .unwrap_or(false)
    }

    pub fn bundled_images(&self) -> PathBuf {
        self.resources.join("images").join(format!("drivecentral-images-{}.tar", self.version))
    }

    pub fn load_images(&self) -> Result<(), String> {
        let tar = self.bundled_images();
        if !tar.exists() {
            return Err(format!(
                "As imagens do Drive Central {} não foram encontradas. Reinstale o aplicativo.",
                self.version
            ));
        }
        let tar_str = tar.to_string_lossy().to_string();
        let out = self.raw(&["load", "--input", &tar_str]).map_err(|e| e.to_string())?;
        if out.status.success() {
            Ok(())
        } else {
            Err("Falha ao carregar as imagens do Drive Central no Docker.".into())
        }
    }

    pub fn containers(&self, rclone_pass: &str) -> Vec<ContainerState> {
        let Ok(out) = self.compose(ComposeAction::Ps, rclone_pass) else {
            return vec![];
        };
        parse_ps(&String::from_utf8_lossy(&out.stdout))
    }
}

pub fn parse_ps(text: &str) -> Vec<ContainerState> {
    let mut values: Vec<serde_json::Value> = Vec::new();
    let trimmed = text.trim();

    if trimmed.starts_with('[') {
        if let Ok(serde_json::Value::Array(items)) = serde_json::from_str(trimmed) {
            values = items;
        }
    } else {
        values = trimmed.lines().filter_map(|l| serde_json::from_str(l).ok()).collect();
    }

    values
        .iter()
        .map(|v| ContainerState {
            service: v["Service"].as_str().unwrap_or("").to_string(),
            state: v["State"].as_str().unwrap_or("").to_string(),
            health: v["Health"].as_str().unwrap_or("").to_string(),
            exit_code: v["ExitCode"].as_i64().unwrap_or(0),
        })
        .collect()
}

pub fn find_docker() -> Option<PathBuf> {
    if let Some(paths) = std::env::var_os("PATH") {
        for dir in std::env::split_paths(&paths) {
            let candidate = dir.join("docker.exe");
            if candidate.is_file() {
                return Some(candidate);
            }
        }
    }

    let default = PathBuf::from(r"C:\Program Files\Docker\Docker\resources\bin\docker.exe");
    default.is_file().then_some(default)
}

pub fn docker_desktop_exe() -> Option<PathBuf> {
    let p = PathBuf::from(r"C:\Program Files\Docker\Docker\Docker Desktop.exe");
    p.is_file().then_some(p)
}

/// true = porta livre em 127.0.0.1.
pub fn port_free(port: u16) -> bool {
    TcpListener::bind(SocketAddr::from(([127, 0, 0, 1], port))).is_ok()
}

/// Consulta /health/ready do Drive Central (sem dependências HTTP externas).
pub fn app_ready() -> bool {
    let addr = SocketAddr::from(([127, 0, 0, 1], APP_PORT));
    let Ok(mut stream) = TcpStream::connect_timeout(&addr, Duration::from_secs(2)) else {
        return false;
    };
    let _ = stream.set_read_timeout(Some(Duration::from_secs(5)));
    let request = "GET /health/ready HTTP/1.1\r\nHost: 127.0.0.1:8080\r\nAccept: application/json\r\nConnection: close\r\n\r\n";
    if stream.write_all(request.as_bytes()).is_err() {
        return false;
    }
    let mut buf = [0u8; 64];
    match stream.read(&mut buf) {
        Ok(n) => String::from_utf8_lossy(&buf[..n]).starts_with("HTTP/1.1 200"),
        Err(_) => false,
    }
}

/// Espaço livre (bytes) no volume de `path`.
#[cfg(windows)]
pub fn free_space(path: &Path) -> Option<u64> {
    use windows_sys::Win32::Storage::FileSystem::GetDiskFreeSpaceExW;
    let wide: Vec<u16> = path.as_os_str().to_string_lossy().encode_utf16().chain(std::iter::once(0)).collect();
    let mut free: u64 = 0;
    let ok = unsafe { GetDiskFreeSpaceExW(wide.as_ptr(), &mut free, std::ptr::null_mut(), std::ptr::null_mut()) };
    (ok != 0).then_some(free)
}

#[cfg(not(windows))]
pub fn free_space(_: &Path) -> Option<u64> {
    None
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn parses_ps_json_lines_and_arrays() {
        let lines = "{\"Service\":\"web\",\"State\":\"running\",\"Health\":\"healthy\",\"ExitCode\":0}\n{\"Service\":\"init\",\"State\":\"exited\",\"Health\":\"\",\"ExitCode\":0}";
        let parsed = parse_ps(lines);
        assert_eq!(parsed.len(), 2);
        assert_eq!(parsed[0].service, "web");

        let array = "[{\"Service\":\"app\",\"State\":\"running\",\"Health\":\"starting\",\"ExitCode\":0}]";
        assert_eq!(parse_ps(array)[0].health, "starting");
    }
}
