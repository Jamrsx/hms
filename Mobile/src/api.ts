const API_URL = 'https://hms.nexiodev.site/api';
const TIMEOUT_MS = 20000;
const UPLOAD_TIMEOUT_MS = 60000;

export type Profile = {
  user: {
    id: number;
    name: string;
    email: string;
    must_change_password: boolean;
  };
  timed_in_at: string | null;
  device_name: string;
  hotel: { name: string; timezone: string };
};

export type Credentials = {
  deviceToken?: string | null;
  token?: string | null;
};

/** `code` is the server's reason, or 'network' when it could not be reached. */
export class ApiError extends Error {
  constructor(message: string, public code: string) {
    super(message);
  }
}

export async function api<T>(
  method: 'GET' | 'POST',
  path: string,
  { deviceToken, token }: Credentials,
  body?: object,
): Promise<T> {
  const upload = body instanceof FormData;
  const controller = new AbortController();
  const timer = setTimeout(
    () => controller.abort(),
    upload ? UPLOAD_TIMEOUT_MS : TIMEOUT_MS,
  );
  let status: number;
  let data: any;

  try {
    const response = await fetch(`${API_URL}/${path}`, {
      method,
      headers: {
        Accept: 'application/json',
        ...(upload ? {} : { 'Content-Type': 'application/json' }),
        ...(deviceToken ? { 'X-Device-Token': deviceToken } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      body: upload ? body : body ? JSON.stringify(body) : undefined,
      signal: controller.signal,
    });
    status = response.status;
    data = await response.json().catch(() => null);
  } catch {
    throw new ApiError(
      "Can't reach the server. Check the internet and try again.",
      'network',
    );
  } finally {
    clearTimeout(timer);
  }

  if (status >= 200 && status < 300 && data !== null) {
    return data as T;
  }

  if (status === 401) {
    throw new ApiError('Please log in again.', 'signed_out');
  }

  if (status === 422 && data?.errors) {
    const messages = Object.values(data.errors).flat() as string[];
    throw new ApiError(messages.join('\n'), 'invalid');
  }

  if (status === 429) {
    throw new ApiError(
      'Too many tries. Wait a minute, then try again.',
      'too_many',
    );
  }

  if (status === 403) {
    throw new ApiError(
      data?.message || "You can't do that.",
      data?.code || 'forbidden',
    );
  }

  throw new ApiError(
    'Something went wrong on the server. Try again.',
    'server',
  );
}
