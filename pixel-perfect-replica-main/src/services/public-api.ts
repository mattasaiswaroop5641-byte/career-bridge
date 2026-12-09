import {
  API_BASE_URL,
  apiClient,
  apiErrorMessage,
  unwrapResponse,
} from "@/services/api-client";
import type { ApiResponse, Category, Job, JobSearch, PaginatedJobs } from "@/types/careerbridge";

export { API_BASE_URL, apiErrorMessage, unwrapResponse };

export const endpoints = {
  featured: "/jobs/featured",
  jobs: "/jobs",
  jobDetails: (id: string | number) => `/jobs/${encodeURIComponent(String(id))}`,
  categories: "/categories",
  statistics: "/stats",
};

function cleanQueryParams(params?: JobSearch): Record<string, string | number> | undefined {
  if (!params) return undefined;
  const cleaned: Record<string, string | number> = {};
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && value !== "") {
      cleaned[key] = value;
    }
  }
  return cleaned;
}

export async function getPublicData<T>(path: string, params?: JobSearch): Promise<T> {
  const cleanedParams = cleanQueryParams(params);
  const response = await apiClient.get<ApiResponse<T>>(
    path,
    cleanedParams ? { params: cleanedParams } : undefined,
  );
  return unwrapResponse(response.data);
}

export function normalizeJobsPayload(
  payload: Job[] | { jobs?: Job[] | undefined } | PaginatedJobs,
): PaginatedJobs {
  if (Array.isArray(payload)) {
    return {
      items: payload,
      pagination: {
        current_page: 1,
        per_page: payload.length || 10,
        total: payload.length,
        total_pages: payload.length > 0 ? 1 : 0,
      },
    };
  }

  if ("items" in payload && Array.isArray(payload.items)) {
    return payload;
  }

  const legacyJobs = "jobs" in payload && Array.isArray(payload.jobs) ? payload.jobs : [];
  return {
    items: legacyJobs,
    pagination: {
      current_page: 1,
      per_page: legacyJobs.length || 10,
      total: legacyJobs.length,
      total_pages: legacyJobs.length > 0 ? 1 : 0,
    },
  };
}

export const publicApi = {
  featured: () => getPublicData<Job[]>(endpoints.featured),
  search: async (params: JobSearch): Promise<PaginatedJobs> => {
    const raw = await getPublicData<Job[] | { jobs?: Job[] | undefined } | PaginatedJobs>(
      endpoints.jobs,
      params,
    );
    return normalizeJobsPayload(raw);
  },
  jobDetails: (id: string | number) => getPublicData<Job>(endpoints.jobDetails(id)),
  categories: () => getPublicData<Category[]>(endpoints.categories),
};
