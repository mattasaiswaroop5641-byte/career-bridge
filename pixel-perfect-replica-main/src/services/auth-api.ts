import {
  apiClient,
  clearCsrfTokenInMemory,
  setCsrfTokenInMemory,
  unwrapResponse,
} from "@/services/api-client";
import type {
  ApiResponse,
  AuthUser,
  LoginPayload,
  RegisterPayload,
  ResetPasswordPayload,
  UserRole,
} from "@/types/careerbridge";

export const authEndpoints = {
  csrf: "/auth/csrf",
  register: "/auth/register",
  login: "/auth/login",
  logout: "/auth/logout",
  me: "/auth/me",
  forgotPassword: "/auth/forgot-password",
  resetPassword: "/auth/reset-password",
};

export function getDashboardPathForRole(
  role: UserRole,
): "/student/dashboard" | "/employer/dashboard" | "/admin/dashboard" {
  if (role === "employer") return "/employer/dashboard";
  if (role === "admin") return "/admin/dashboard";
  return "/student/dashboard";
}

export const authApi = {
  async fetchCsrf(): Promise<string> {
    const response = await apiClient.get<ApiResponse<{ csrf_token: string }>>(authEndpoints.csrf);
    const data = unwrapResponse(response.data);
    setCsrfTokenInMemory(data.csrf_token);
    return data.csrf_token;
  },

  async register(payload: RegisterPayload): Promise<AuthUser> {
    const response = await apiClient.post<ApiResponse<{ user: AuthUser }>>(
      authEndpoints.register,
      payload,
    );
    const data = unwrapResponse(response.data);
    return data.user;
  },

  async login(payload: LoginPayload): Promise<AuthUser> {
    const response = await apiClient.post<ApiResponse<{ user: AuthUser; csrf_token?: string }>>(
      authEndpoints.login,
      payload,
    );
    const data = unwrapResponse(response.data);
    if (data.csrf_token) {
      setCsrfTokenInMemory(data.csrf_token);
    }
    return data.user;
  },

  async me(): Promise<AuthUser> {
    const response = await apiClient.get<ApiResponse<{ user: AuthUser; csrf_token?: string }>>(
      authEndpoints.me,
    );
    const data = unwrapResponse(response.data);
    if (data.csrf_token) {
      setCsrfTokenInMemory(data.csrf_token);
    }
    return data.user;
  },

  async logout(): Promise<void> {
    try {
      const response = await apiClient.post<ApiResponse<Record<string, never>>>(
        authEndpoints.logout,
        {},
      );
      unwrapResponse(response.data);
    } finally {
      clearCsrfTokenInMemory();
    }
  },

  async forgotPassword(email: string): Promise<{ message: string; smtp_configured: boolean }> {
    const response = await apiClient.post<
      ApiResponse<{ delivery_method: string; smtp_configured: boolean }>
    >(authEndpoints.forgotPassword, { email });
    const data = unwrapResponse(response.data);
    return {
      message: response.data.message,
      smtp_configured: data.smtp_configured,
    };
  },

  async resetPassword(payload: ResetPasswordPayload): Promise<string> {
    const response = await apiClient.post<ApiResponse<Record<string, never>>>(
      authEndpoints.resetPassword,
      payload,
    );
    unwrapResponse(response.data);
    return response.data.message;
  },
};
