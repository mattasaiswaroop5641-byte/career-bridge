import axios from "axios";
import type { ApiResponse } from "@/types/careerbridge";

export const API_BASE_URL =
  import.meta.env["VITE_API_BASE_URL"] || "http://localhost/careerbridge-backend/api/v1";

// Keep CSRF token strictly in JS memory (never in localStorage or sessionStorage)
let inMemoryCsrfToken: string | null = null;

export function getCsrfTokenInMemory(): string | null {
  return inMemoryCsrfToken;
}

export function setCsrfTokenInMemory(token: string | null): void {
  inMemoryCsrfToken = token && token.trim() !== "" ? token.trim() : null;
}

export function clearCsrfTokenInMemory(): void {
  inMemoryCsrfToken = null;
}

export const apiClient = axios.create({
  baseURL: API_BASE_URL,
  withCredentials: true,
  timeout: 10000,
  headers: {
    Accept: "application/json",
  },
});

const MUTATING_METHODS = new Set(["post", "put", "patch", "delete"]);

async function ensureCsrfToken(): Promise<string | null> {
  if (inMemoryCsrfToken) {
    return inMemoryCsrfToken;
  }

  const response = await axios.get<ApiResponse<{ csrf_token: string }>>(
    `${API_BASE_URL}/auth/csrf`,
    {
      withCredentials: true,
      timeout: 10000,
      headers: { Accept: "application/json" },
    },
  );

  const token = response.data?.data?.csrf_token ?? null;
  setCsrfTokenInMemory(token);
  return inMemoryCsrfToken;
}

apiClient.interceptors.request.use(async (config) => {
  const method = (config.method ?? "get").toLowerCase();
  if (MUTATING_METHODS.has(method)) {
    const token = await ensureCsrfToken();
    if (token) {
      config.headers = config.headers ?? {};
      config.headers["X-CSRF-Token"] = token;
    }
  }
  return config;
});

export class ApiRequestError extends Error {
  status: number;
  errors: Record<string, string[]>;

  constructor(message: string, status = 400, errors: Record<string, string[]> = {}) {
    super(message);
    this.name = "ApiRequestError";
    this.status = status;
    this.errors = errors;
  }
}

export function unwrapResponse<T>(response: ApiResponse<T>): T {
  if (!response.success) {
    throw new ApiRequestError(
      response.message || "The request could not be completed.",
      400,
      response.errors ?? {},
    );
  }
  return response.data;
}

export function apiErrorMessage(error: unknown): string {
  if (error instanceof ApiRequestError) {
    return error.message;
  }
  if (axios.isAxiosError(error)) {
    const body = error.response?.data as
      | { message?: string; errors?: Record<string, string[]> }
      | undefined;
    if (body?.message) return body.message;
    if (!error.response) return "We couldn’t connect to the service. Please try again shortly.";
    if (error.response.status === 401) return "Please sign in to continue.";
    if (error.response.status === 403)
      return "You don’t have permission to access this information.";
    if (error.response.status === 404) return "This information is not available.";
    if (error.response.status === 429)
      return "Too many attempts. Please wait a moment and try again.";
  }
  return error instanceof Error ? error.message : "Something went wrong. Please try again.";
}

export function apiFieldErrors(error: unknown): Record<string, string[]> {
  if (error instanceof ApiRequestError) {
    return error.errors;
  }
  if (axios.isAxiosError(error)) {
    const body = error.response?.data as { errors?: Record<string, string[]> } | undefined;
    if (body?.errors && typeof body.errors === "object") {
      return body.errors;
    }
  }
  return {};
}
