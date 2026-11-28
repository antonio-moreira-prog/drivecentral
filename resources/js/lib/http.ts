/**
 * Cliente mínimo para os endpoints JSON (upload em partes, OAuth). Envia o
 * token CSRF do Laravel (cookie XSRF-TOKEN) e trata erros em português.
 */
export class HttpError extends Error {
    constructor(
        message: string,
        public status: number,
        public body: Record<string, unknown> = {},
    ) {
        super(message);
    }
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export async function request<T>(
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    url: string,
    body?: unknown,
    signal?: AbortSignal,
): Promise<T> {
    const isBinary = body instanceof Blob;
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': xsrfToken(),
    };

    if (body !== undefined) {
        headers['Content-Type'] = isBinary
            ? 'application/octet-stream'
            : 'application/json';
    }

    let response: Response;

    try {
        const init: RequestInit = {
            method,
            headers,
            credentials: 'same-origin',
            signal,
        };

        if (body !== undefined && method !== 'GET') {
            init.body = isBinary ? body : JSON.stringify(body);
        }

        response = await fetch(url, init);
    } catch (error) {
        if ((error as Error).name === 'AbortError') {
            throw error;
        }

        throw new HttpError(
            'Não foi possível falar com o Drive Central. Ele ainda está em execução?',
            0,
        );
    }

    const data = (await response.json().catch(() => ({}))) as Record<
        string,
        unknown
    >;

    if (!response.ok) {
        const errors = data.errors as Record<string, string[]> | undefined;
        const firstError = errors ? Object.values(errors)[0]?.[0] : undefined;
        const message =
            firstError ??
            (typeof data.message === 'string' && data.message !== ''
                ? data.message
                : null) ??
            (response.status === 419
                ? 'Sua sessão expirou. Recarregue a página.'
                : `Erro ${response.status}.`);

        throw new HttpError(message, response.status, data);
    }

    return data as T;
}
