// Launcher do Drive Central. Apenas chama comandos fixos do backend Rust.
const { invoke } = window.__TAURI__.core;
const { listen } = window.__TAURI__.event;

const $ = (id) => document.getElementById(id);

const LABELS = {
  checking: 'Verificando…',
  running: 'Em execução',
  starting: 'Iniciando…',
  busy: 'Aguarde…',
  stopped: 'Parado',
  error: 'Erro',
  engine_stopped: 'Docker Desktop parado',
  docker_missing: 'Docker Desktop não encontrado',
};

let busy = false;

function setState(state, message) {
  $('status-card').dataset.state = state;
  $('state-label').textContent = LABELS[state] ?? state;
  $('state-message').textContent = message ?? '';

  const running = state === 'running';
  $('btn-open').disabled = busy || !running;
  $('btn-backup').disabled = busy || !running;
  $('btn-stop').disabled = busy || !['running', 'starting', 'error'].includes(state);
  $('btn-start').disabled = busy || running || state === 'docker_missing';
  $('btn-docker-download').hidden = state !== 'docker_missing';
}

function showError(message, state) {
  $('error-text').textContent = message;
  $('error').hidden = false;
  if (state === 'docker_missing') $('btn-docker-download').hidden = false;
}

function clearError() {
  $('error').hidden = true;
  $('btn-docker-download').hidden = true;
}

function setProgress(text) {
  $('progress').hidden = !text;
  $('progress').textContent = text ?? '';
}

async function refresh() {
  if (busy) return;
  try {
    const s = await invoke('status');
    setState(s.state, s.message);
    $('versions').textContent = `Launcher ${s.launcher_version} · Aplicação ${s.app_version}`;
    if (s.state === 'docker_missing') showError(s.message, s.state);
  } catch (e) {
    setState('error', e?.message ?? String(e));
  }
}

async function run(action, label) {
  busy = true;
  clearError();
  setState('busy', label);
  try {
    const result = await invoke(action);
    return result;
  } catch (e) {
    showError(e?.message ?? String(e), e?.code);
    return null;
  } finally {
    busy = false;
    setProgress('');
    await refresh();
  }
}

$('btn-start').addEventListener('click', () => run('start', 'Iniciando o Drive Central…'));
$('btn-stop').addEventListener('click', () => run('stop', 'Parando…'));
$('btn-open').addEventListener('click', () => invoke('open_app').catch((e) => showError(e?.message ?? String(e))));
$('btn-data').addEventListener('click', () => invoke('open_data_dir').catch((e) => showError(e?.message ?? String(e))));
$('btn-docker-download').addEventListener('click', () => invoke('open_docker_download'));

$('btn-backup').addEventListener('click', async () => {
  const msg = await run('backup', 'Gerando backup…');
  if (msg) setProgress(msg);
});

$('btn-diagnostics').addEventListener('click', async () => {
  $('diag-panel').hidden = false;
  $('diag-panel').open = true;
  $('diag-output').textContent = 'Coletando informações…';
  try {
    $('diag-output').textContent = await invoke('diagnostics');
  } catch (e) {
    $('diag-output').textContent = e?.message ?? String(e);
  }
});

listen('launcher://progress', (event) => setProgress(event.payload));

refresh();
setInterval(refresh, 5000);
