import { API_BASE_URL, apiClient, unwrapResponse } from "@/services/api-client";
import type {
  ApiResponse,
  EmployerApplicantItem,
  EmployerDashboardData,
  EmployerJobItem,
  EmployerJobPayload,
  EmployerProfile,
  EmployerProfileUpdatePayload,
  InterviewChatThread,
} from "@/types/careerbridge";

export const employerEndpoints = {
  dashboard: "/employer/dashboard",
  profile: "/employer/profile",
  jobs: "/employer/jobs",
  jobById: (id: number | string) => `/employer/jobs/${id}`,
  closeJob: (id: number | string) => `/employer/jobs/${id}/close`,
  jobApplicants: (id: number | string) => `/employer/jobs/${id}/applicants`,
  updateApplicationStatus: (appId: number | string) => `/employer/applications/${appId}/status`,
  applicantResumeDownload: (appId: number | string) => `/employer/applications/${appId}/resume`,
  applicantAchievementFileDownload: (appId: number | string, filename: string) =>
    `/employer/applications/${appId}/achievement-file/${encodeURIComponent(filename)}`,
  interviewChat: (appId: number | string) => `/employer/applications/${appId}/interview-chat`,
};

export const employerApi = {
  async getDashboard(): Promise<EmployerDashboardData> {
    const res = await apiClient.get<ApiResponse<EmployerDashboardData>>(employerEndpoints.dashboard);
    return unwrapResponse(res.data);
  },

  async getProfile(): Promise<EmployerProfile & { name: string; email: string }> {
    const res = await apiClient.get<ApiResponse<EmployerProfile & { name: string; email: string }>>(
      employerEndpoints.profile,
    );
    return unwrapResponse(res.data);
  },

  async updateProfile(
    payload: EmployerProfileUpdatePayload,
  ): Promise<EmployerProfile & { name: string; email: string }> {
    const res = await apiClient.put<ApiResponse<EmployerProfile & { name: string; email: string }>>(
      employerEndpoints.profile,
      payload,
    );
    return unwrapResponse(res.data);
  },

  async listJobs(moderationStatus?: string): Promise<EmployerJobItem[]> {
    const res = await apiClient.get<ApiResponse<EmployerJobItem[]>>(
      employerEndpoints.jobs,
      moderationStatus ? { params: { moderation_status: moderationStatus } } : undefined,
    );
    return unwrapResponse(res.data);
  },

  async getJob(id: number | string): Promise<EmployerJobItem> {
    const res = await apiClient.get<ApiResponse<EmployerJobItem>>(employerEndpoints.jobById(id));
    return unwrapResponse(res.data);
  },

  async createJob(payload: EmployerJobPayload): Promise<EmployerJobItem> {
    const res = await apiClient.post<ApiResponse<EmployerJobItem>>(employerEndpoints.jobs, payload);
    return unwrapResponse(res.data);
  },

  async updateJob(id: number | string, payload: EmployerJobPayload): Promise<EmployerJobItem> {
    const res = await apiClient.put<ApiResponse<EmployerJobItem>>(
      employerEndpoints.jobById(id),
      payload,
    );
    return unwrapResponse(res.data);
  },

  async closeJob(id: number | string): Promise<EmployerJobItem> {
    const res = await apiClient.patch<ApiResponse<EmployerJobItem>>(
      employerEndpoints.closeJob(id),
      {},
    );
    return unwrapResponse(res.data);
  },

  async listJobApplicants(jobId: number | string): Promise<EmployerApplicantItem[]> {
    const res = await apiClient.get<ApiResponse<EmployerApplicantItem[]>>(
      employerEndpoints.jobApplicants(jobId),
    );
    return unwrapResponse(res.data);
  },

  async updateApplicationStatus(
    appId: number | string,
    payload: { status: "reviewed" | "shortlisted" | "rejected"; employer_notes?: string | undefined },
  ): Promise<{ id: number; job_id: number; status: string; employer_notes: string | null; reviewed_at: string }> {
    const res = await apiClient.patch<
      ApiResponse<{ id: number; job_id: number; status: string; employer_notes: string | null; reviewed_at: string }>
    >(employerEndpoints.updateApplicationStatus(appId), payload);
    return unwrapResponse(res.data);
  },

  getApplicantResumeDownloadUrl(appId: number | string): string {
    return `${API_BASE_URL}${employerEndpoints.applicantResumeDownload(appId)}`;
  },

  getApplicantAchievementFileDownloadUrl(appId: number | string, storedName: string): string {
    return `${API_BASE_URL}${employerEndpoints.applicantAchievementFileDownload(appId, storedName)}`;
  },

  async getInterviewChat(appId: number | string): Promise<InterviewChatThread> {
    const res = await apiClient.get<ApiResponse<InterviewChatThread>>(
      employerEndpoints.interviewChat(appId),
    );
    return unwrapResponse(res.data);
  },

  async sendInterviewMessage(appId: number | string, message: string): Promise<InterviewChatThread> {
    const res = await apiClient.post<ApiResponse<InterviewChatThread>>(
      employerEndpoints.interviewChat(appId),
      { message },
    );
    return unwrapResponse(res.data);
  },
};
