export type AccountStatus = 'connected' | 'error';

export type GoogleAccount = {
    id: number;
    label: string;
    email: string | null;
    remote_name: string;
    status: AccountStatus;
    client_kind: 'rclone' | 'custom';
    quota_total: number | null;
    quota_used: number | null;
    quota_free: number | null;
    quota_trashed: number | null;
    reserved: number;
    stored: number;
    available: number | null;
    files_count: number;
    quota_checked_at: string | null;
    last_error: string | null;
};

export type FileStatus =
    | 'uploading'
    | 'staged'
    | 'transferring'
    | 'available'
    | 'failed'
    | 'deleting';

export type DriveFile = {
    id: string;
    name: string;
    size: number;
    mime_type: string | null;
    status: FileStatus;
    status_label: string;
    received_bytes: number;
    error: string | null;
    preview: 'image' | 'pdf' | 'video' | 'audio' | 'text' | null;
    in_drive: boolean;
    drive_location: string | null;
    folder_id: number | null;
    account: { id: number; label: string } | null;
    uploaded_at: string | null;
    created_at: string | null;
    trashed_at: string | null;
};

export type FolderItem = {
    id: number;
    name: string;
    items: number;
    created_at: string | null;
};

export type FolderOption = { id: number; path: string };

export type OAuthSessionState = {
    id: string;
    status:
        | 'starting'
        | 'waiting_user'
        | 'verifying'
        | 'completed'
        | 'failed'
        | 'cancelled';
    auth_url: string | null;
    error: string | null;
    preview: 'image' | 'pdf' | 'video' | 'audio' | 'text' | null;
    in_drive: boolean;
    drive_location: string | null;
    account_id: number | null;
    reconnect: boolean;
    expires_at: string;
};

export type StorageSummary = {
    total: number;
    used: number;
    free: number;
    stored: number;
    accounts: number;
    connected: number;
    files: number;
    pending: number;
    failed: number;
};

export type SearchAccountRef = {
    id: number;
    label: string;
    email: string | null;
};

/** Arquivo/pasta que já existia na conta Google (índice de busca). */
export type DriveSearchResult = {
    id: number;
    name: string;
    is_dir: boolean;
    size: number | null;
    modified_at: string | null;
    path: string;
    location: string[];
    account: SearchAccountRef;
    open_url: string | null;
    folder_url: string | null;
};

/** Arquivo enviado pelo Drive Central encontrado na busca. */
export type SystemSearchResult = Omit<DriveFile, 'account'> & {
    location: string[];
    account: SearchAccountRef | null;
};

export type IndexStatus = 'queued' | 'running' | 'done' | 'failed';

export type SearchIndexAccount = SearchAccountRef & {
    can_index: boolean;
    index_status: IndexStatus | null;
    indexed_count: number | null;
    indexed_at: string | null;
    index_error: string | null;
};
