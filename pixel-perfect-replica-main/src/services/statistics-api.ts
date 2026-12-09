import { z } from "zod";
import { endpoints, getPublicData } from "@/services/public-api";
import type { PlatformStats } from "@/types/careerbridge";

const count = z.number().int().nonnegative().max(Number.MAX_SAFE_INTEGER);
const statisticsSchema = z.object({
  jobs: count,
  employers: count,
  job_seekers: count,
  categories: count,
});

// Empty payloads mean no statistics, not four fabricated zero counts.
export function parseStatistics(data: unknown): PlatformStats | null {
  if (data === null || data === undefined) return null;
  if (Array.isArray(data) && data.length === 0) return null;
  if (typeof data === "object" && !Array.isArray(data) && Object.keys(data).length === 0) {
    return null;
  }
  const result = statisticsSchema.safeParse(data);
  if (!result.success)
    throw new Error("The statistics service returned incomplete or invalid data.");
  return result.data;
}

export const statisticsApi = {
  async get(): Promise<PlatformStats | null> {
    return parseStatistics(await getPublicData<unknown>(endpoints.statistics));
  },
};
