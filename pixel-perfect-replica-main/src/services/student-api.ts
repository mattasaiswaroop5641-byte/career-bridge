import { API_BASE_URL, apiClient, unwrapResponse } from "@/services/api-client";
import type {
  ApiResponse,
  InterviewChatThread,
  ResumeItem,
  ResumeScorePreview,
  SavedJobItem,
  StudentApplication,
  StudentDashboardData,
  StudentFullProfile,
  StudentProfileUpdatePayload,
} from "@/types/careerbridge";

export const studentEndpoints = {
  dashboard: "/student/dashboard",
  profile: "/student/profile",
  uploadAchievementFile: "/student/achievements/file",
  downloadAchievementFile: (filename: string) =>
    `${API_BASE_URL}/student/achievements/file/${encodeURIComponent(filename)}`,
  resumes: "/student/resumes",
  uploadResume: "/student/resume",
  resumeById: (id: number) => `/student/resume/${id}`,
  scoreResume: (id: number) => `/student/resume/${id}/score`,
  downloadResume: (id: number) => `${API_BASE_URL}/student/resume/${id}/download`,
  applications: "/student/applications",
  applicationById: (id: number | string) => `/student/applications/${id}`,
  interviewChat: (id: number | string) => `/student/applications/${id}/interview-chat`,
  savedJobs: "/student/saved-jobs",
  applyJob: (jobId: string | number) => `/jobs/${jobId}/apply`,
  saveJob: (jobId: string | number) => `/jobs/${jobId}/save`,
};

export const MAX_RESUME_FILE_BYTES = 20 * 1024 * 1024;
export const ALLOWED_RESUME_EXTENSIONS = [".pdf", ".docx"] as const;

export function validateResumeClientFile(file: File | null | undefined): string | null {
  if (!file) {
    return "Please choose a PDF or DOCX resume file.";
  }
  const lowerName = file.name.toLowerCase();
  const hasAllowedExt = ALLOWED_RESUME_EXTENSIONS.some((ext) => lowerName.endsWith(ext));
  if (!hasAllowedExt) {
    return "Only PDF (.pdf) and Word (.docx) files are permitted.";
  }
  if (file.size <= 0 || file.size > MAX_RESUME_FILE_BYTES) {
    return "Resume size must be between 1 byte and 20 MB.";
  }
  return null;
}

export const studentApi = {
  async getDashboard(): Promise<StudentDashboardData> {
    const res = await apiClient.get<ApiResponse<StudentDashboardData>>(studentEndpoints.dashboard);
    return unwrapResponse(res.data);
  },

  async getProfile(): Promise<StudentFullProfile> {
    const res = await apiClient.get<ApiResponse<StudentFullProfile>>(studentEndpoints.profile);
    return unwrapResponse(res.data);
  },

  async updateProfile(payload: StudentProfileUpdatePayload): Promise<StudentFullProfile> {
    const res = await apiClient.put<ApiResponse<StudentFullProfile>>(
      studentEndpoints.profile,
      payload,
    );
    return unwrapResponse(res.data);
  },

  async getResumes(): Promise<ResumeItem[]> {
    const res = await apiClient.get<ApiResponse<ResumeItem[]>>(studentEndpoints.resumes);
    return unwrapResponse(res.data);
  },

  async uploadResume(file: File, isPrimary = true): Promise<ResumeItem> {
    const formData = new FormData();
    formData.append("resume", file);
    formData.append("is_primary", isPrimary ? "true" : "false");

    const res = await apiClient.post<ApiResponse<ResumeItem>>(
      studentEndpoints.uploadResume,
      formData,
      { timeout: 60000 },
    );
    return unwrapResponse(res.data);
  },

  async deleteResume(id: number): Promise<void> {
    const res = await apiClient.delete<ApiResponse<Record<string, never>>>(
      studentEndpoints.resumeById(id),
    );
    unwrapResponse(res.data);
  },

  async previewResumeScore(
    resumeId: number | string,
    jobId?: number | string,
  ): Promise<ResumeScorePreview> {
    const res = await apiClient.get<ApiResponse<ResumeScorePreview>>(
      studentEndpoints.scoreResume(Number(resumeId)),
      jobId ? { params: { job_id: jobId } } : undefined,
    );
    return unwrapResponse(res.data);
  },

  async uploadAchievementFile(file: File): Promise<{
    attachment_filename: string;
    attachment_stored_name: string;
    attachment_mime: string;
    attachment_size: number;
    storage_path: string;
  }> {
    const formData = new FormData();
    formData.append("file", file);
    const res = await apiClient.post<
      ApiResponse<{
        attachment_filename: string;
        attachment_stored_name: string;
        attachment_mime: string;
        attachment_size: number;
        storage_path: string;
      }>
    >(studentEndpoints.uploadAchievementFile, formData, { timeout: 60000 });
    return unwrapResponse(res.data);
  },

  getAchievementDownloadUrl(storedName: string): string {
    return studentEndpoints.downloadAchievementFile(storedName);
  },

  async getApplications(status?: string): Promise<StudentApplication[]> {
    const res = await apiClient.get<ApiResponse<StudentApplication[]>>(
      studentEndpoints.applications,
      status ? { params: { status } } : undefined,
    );
    return unwrapResponse(res.data);
  },

  async getApplicationDetails(id: number | string): Promise<StudentApplication> {
    const res = await apiClient.get<ApiResponse<StudentApplication>>(
      studentEndpoints.applicationById(id),
    );
    return unwrapResponse(res.data);
  },

  async getInterviewChat(appId: number | string): Promise<InterviewChatThread> {
    const res = await apiClient.get<ApiResponse<InterviewChatThread>>(
      studentEndpoints.interviewChat(appId),
    );
    return unwrapResponse(res.data);
  },

  async sendInterviewMessage(appId: number | string, message: string): Promise<InterviewChatThread> {
    const res = await apiClient.post<ApiResponse<InterviewChatThread>>(
      studentEndpoints.interviewChat(appId),
      { message },
    );
    return unwrapResponse(res.data);
  },

  async applyToJob(
    jobId: string | number,
    payload: { resume_id?: number | undefined; cover_letter?: string | undefined },
  ): Promise<StudentApplication> {
    const res = await apiClient.post<ApiResponse<StudentApplication>>(
      studentEndpoints.applyJob(jobId),
      payload,
    );
    return unwrapResponse(res.data);
  },

  async getSavedJobs(): Promise<SavedJobItem[]> {
    const res = await apiClient.get<ApiResponse<SavedJobItem[]>>(studentEndpoints.savedJobs);
    return unwrapResponse(res.data);
  },

  async saveJob(jobId: string | number): Promise<void> {
    const res = await apiClient.post<ApiResponse<Record<string, never>>>(
      studentEndpoints.saveJob(jobId),
      {},
    );
    unwrapResponse(res.data);
  },

  async unsaveJob(jobId: string | number): Promise<void> {
    const res = await apiClient.delete<ApiResponse<Record<string, never>>>(
      studentEndpoints.saveJob(jobId),
    );
    unwrapResponse(res.data);
  },
};
