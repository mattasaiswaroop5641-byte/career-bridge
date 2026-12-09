import { apiClient, unwrapResponse } from "@/services/api-client";
import type {
  AdminDashboardData,
  AdminJobItem,
  ApiResponse,
  PaginatedAdminJobs,
} from "@/types/careerbridge";

export const adminEndpoints = {
  dashboard: "/admin/dashboard",
  jobs: "/admin/jobs",
  jobById: (id: number | string) => `/admin/jobs/${id}`,
  moderateJob: (id: number | string) => `/admin/jobs/${id}/moderation`,
};

export const adminApi = {
  async getDashboard(): Promise<AdminDashboardData> {
    const res = await apiClient.get<ApiResponse<AdminDashboardData>>(adminEndpoints.dashboard);
    return unwrapResponse(res.data);
  },

  async listJobs(params?: {
    moderation_status?: string | undefined;
    source?: string | undefined;
    keyword?: string | undefined;
    page?: number | undefined;
    per_page?: number | undefined;
  }): Promise<PaginatedAdminJobs> {
    const clean: Record<string, string | number> = {};
    if (params) {
      for (const [k, v] of Object.entries(params)) {
        if (v !== undefined && v !== "") clean[k] = v;
      }
    }
    const res = await apiClient.get<ApiResponse<PaginatedAdminJobs>>(adminEndpoints.jobs, {
      params: clean,
    });
    return unwrapResponse(res.data);
  },

  async getJob(id: number | string): Promise<AdminJobItem> {
    const res = await apiClient.get<ApiResponse<AdminJobItem>>(adminEndpoints.jobById(id));
    return unwrapResponse(res.data);
  },

  async moderateJob(
    id: number | string,
    payload: { action: "approve" | "reject"; moderation_notes?: string | undefined },
  ): Promise<AdminJobItem> {
    const res = await apiClient.patch<ApiResponse<AdminJobItem>>(
      adminEndpoints.moderateJob(id),
      payload,
    );
    return unwrapResponse(res.data);
  },
};
