import { describe, expect, it } from "vitest";
import { unwrapResponse, endpoints, normalizeJobsPayload } from "@/services/public-api";
import { safeExternalUrl } from "@/components/careerbridge/job-card";

describe("Homepage backend rules", () => {
  it("uses the confirmed GET /stats endpoint", () => {
    expect(endpoints.statistics).toBe("/stats");
    expect(endpoints.jobDetails(42)).toBe("/jobs/42");
  });
  it("never treats an unsuccessful backend response as saved data", () => {
    expect(() => unwrapResponse({ success: false, message: "Rejected", data: { id: 12 } })).toThrow(
      "Rejected",
    );
  });
  it("returns successful backend data unchanged without fabricated jobs", () => {
    expect(unwrapResponse({ success: true, message: "OK", data: [] })).toEqual([]);
  });
  it("normalizes standard backend paginated jobs payloads cleanly", () => {
    const normalized = normalizeJobsPayload({
      items: [],
      pagination: { current_page: 1, per_page: 10, total: 0, total_pages: 0 },
    });
    expect(normalized.items).toEqual([]);
    expect(normalized.pagination.total).toBe(0);
  });
  it("permits original HTTPS application links", () => {
    expect(safeExternalUrl("https://example.com/careers/12")).toBe(
      "https://example.com/careers/12",
    );
  });
  it("rejects script URLs supplied as external application links", () => {
    expect(safeExternalUrl("javascript:alert(1)")).toBeUndefined();
  });
});
