<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rclone
    |--------------------------------------------------------------------------
    |
    | Cada conta Google é um remote independente (gdrive01 ... gdrive10). O
    | Laravel é a fonte de verdade sobre onde cada arquivo está; o Rclone é
    | usado apenas como cliente do Google Drive, sempre com argumentos
    | separados (nunca via shell).
    |
    */

    'rclone' => [
        'binary' => env('DC_RCLONE_BINARY', 'rclone'),
        'config' => env('DC_RCLONE_CONFIG', storage_path('app/private/rclone/rclone.conf')),

        // Arquivo com a senha que criptografa o rclone.conf. No Desktop ele é
        // entregue como Docker secret pelo launcher (protegido por DPAPI).
        'password_file' => env('DC_RCLONE_PASSWORD_FILE', '/run/secrets/rclone_config_pass'),

        'remote_prefix' => 'gdrive',
        'max_accounts' => (int) env('DC_MAX_ACCOUNTS', 10),

        // drive.file: o app só altera/lê o conteúdo dos arquivos que ele mesmo
        // criou. drive.metadata.readonly: permite LISTAR nomes e pastas dos
        // arquivos que já existiam na conta (busca), sem ler o conteúdo deles.
        'drive_scope' => env('DC_DRIVE_SCOPE', 'drive.file,drive.metadata.readonly'),

        // Pasta raiz criada em cada conta Google.
        'remote_root' => 'DriveCentral',

        'timeouts' => [
            'quick' => 60,
            'transfer' => (int) env('DC_TRANSFER_TIMEOUT', 21000),
            'index' => (int) env('DC_INDEX_TIMEOUT', 3000),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | OAuth (fluxo oficial do Rclone)
    |--------------------------------------------------------------------------
    |
    | O Rclone abre um servidor de callback fixo em 127.0.0.1:53682. Dentro do
    | Docker, um encaminhador filtrado (drivecentral:oauth-proxy) escuta na porta 53683 do container
    | (publicada como 127.0.0.1:53682 no Windows) e entrega a esse endereço -
    | equivalente ao "SSH tunnel" documentado pelo Rclone.
    |
    */

    'oauth' => [
        'port' => 53682,
        'forward_port' => 53683,
        'timeout' => (int) env('DC_OAUTH_TIMEOUT', 600),
        'forward' => (bool) env('DC_OAUTH_FORWARD', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Uploads
    |--------------------------------------------------------------------------
    */

    'uploads' => [
        'staging_path' => env('DC_STAGING_PATH', storage_path('app/private/staging')),
        'chunk_size' => 8 * 1024 * 1024,
        'max_file_size' => (int) env('DC_MAX_FILE_SIZE', 20 * 1024 * 1024 * 1024),

        // Margem de segurança mantida livre em cada conta Google.
        'account_free_margin' => (int) env('DC_ACCOUNT_FREE_MARGIN', 256 * 1024 * 1024),

        // Espaço mínimo que deve sobrar no disco local de staging.
        'staging_free_margin' => (int) env('DC_STAGING_FREE_MARGIN', 1024 * 1024 * 1024),

        // Uploads parados há mais tempo que isso são descartados.
        'abandon_after_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Busca (índice dos arquivos que já existem nas contas)
    |--------------------------------------------------------------------------
    */

    'search' => [
        // Reindexa automaticamente contas com índice mais antigo que isso.
        'reindex_after_hours' => (int) env('DC_REINDEX_AFTER_HOURS', 24),
        'max_results' => 200,
    ],

    // Versão do produto (fonte única: arquivo VERSION na raiz do projeto).
    'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: 'dev',

    'backups_path' => env('DC_BACKUPS_PATH', storage_path('app/private/backups')),

    // Segredos gerados na primeira execução (APP_KEY, senhas do MySQL).
    'secrets_path' => env('DC_SECRETS_DIR', ''),

];
