import { beforeEach, describe, expect, it, vi } from "vitest";
import { getPublicData } from "@/services/public-api";
import { parseStatistics, statisticsApi } from "@/services/statistics-api";

vi.mock("@/services/public-api", () => ({
  endpoints: { statistics: "/stats" },
  getPublicData: vi.fn(),
}));

describe("Statistics integration preparation", () => {
  beforeEach(() => vi.clearAllMocks());

  it("requests GET /stats through the shared service transport", async () => {
    vi.mocked(getPublicData).mockResolvedValue(null);
    expect(await statisticsApi.get()).toBeNull();
    expect(getPublicData).toHaveBeenCalledWith("/stats");
  });

  it.each([null, {}, []])("does not fabricate counts for empty data %j", (data) => {
    expect(parseStatistics(data)).toBeNull();
  });

  it("preserves real backend counts, including explicit zeros", () => {
    const data = { jobs: 0, employers: 7, job_seekers: 120, categories: 6 };
    expect(parseStatistics(data)).toEqual(data);
  });

  it("rejects incomplete counts rather than supplying missing values", () => {
    expect(() => parseStatistics({ jobs: 12 })).toThrow("incomplete or invalid data");
  });

  it.each([-1, 1.5, "12", null])("rejects an invalid count %j", (jobs) => {
    expect(() =>
      parseStatistics({ jobs, employers: 7, job_seekers: 120, categories: 6 }),
    ).toThrow();
  });

  it("propagates backend failures instead of returning fabricated statistics", async () => {
    vi.mocked(getPublicData).mockRejectedValue(new Error("Service unavailable"));
    await expect(statisticsApi.get()).rejects.toThrow("Service unavailable");
  });
});
