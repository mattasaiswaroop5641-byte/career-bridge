import { describe, expect, it } from "vitest";
import {
  formatJobSourceLabel,
  resolveJobApplicationAction,
  validateExternalApplicationUrl,
} from "@/lib/job-navigation";
import { safeExternalUrl } from "@/components/careerbridge/job-card";

describe("Job application navigation and external URL validation", () => {
  it("redirects Jooble jobs only to their validated original HTTP/HTTPS URL in a new tab", () => {
    const action = resolveJobApplicationAction({
      id: 101,
      source: "Jooble",
      apply_url: "https://in.jooble.org/desc/987654321",
    });

    expect(action).toEqual({
      kind: "external",
      url: "https://in.jooble.org/desc/987654321",
      providerLabel: "Jooble",
      label: "Apply Now",
      target: "_blank",
      rel: "noopener noreferrer nofollow",
    });
  });

  it("redirects Adzuna jobs only to their validated original HTTP/HTTPS URL in a new tab", () => {
    const action = resolveJobApplicationAction({
      id: 102,
      source: "adzuna",
      external_url: "https://www.adzuna.in/land/ad/123456789?se=abc",
    });

    expect(action).toEqual({
      kind: "external",
      url: "https://www.adzuna.in/land/ad/123456789?se=abc",
      providerLabel: "Adzuna",
      label: "Apply Now",
      target: "_blank",
      rel: "noopener noreferrer nofollow",
    });
  });

  it("keeps employer-posted job applications inside CareerBridge", () => {
    const action = resolveJobApplicationAction({
      id: 103,
      source: "employer",
      apply_url: "https://evil.example.com/should-not-redirect",
    });

    expect(action).toEqual({
      kind: "internal",
      jobId: 103,
      label: "Apply Now",
    });
  });

  it("rejects bare Jooble and Adzuna homepages and never fabricates fallback URLs", () => {
    expect(validateExternalApplicationUrl("https://in.jooble.org/")).toBeUndefined();
    expect(validateExternalApplicationUrl("https://jooble.org")).toBeUndefined();
    expect(validateExternalApplicationUrl("https://www.adzuna.in/")).toBeUndefined();
    expect(validateExternalApplicationUrl("https://adzuna.com")).toBeUndefined();

    const missingAction = resolveJobApplicationAction({
      id: 104,
      source: "jooble",
      apply_url: "https://in.jooble.org/",
    });
    expect(missingAction.kind).toBe("unavailable");
  });

  it("allows only HTTP/HTTPS URLs and rejects script/data/ftp schemes", () => {
    expect(safeExternalUrl("https://careers.company.in/jobs/42")).toBe(
      "https://careers.company.in/jobs/42",
    );
    expect(safeExternalUrl("http://careers.company.in/jobs/42")).toBe(
      "http://careers.company.in/jobs/42",
    );
    expect(safeExternalUrl("javascript:alert(1)")).toBeUndefined();
    expect(safeExternalUrl("data:text/html,<script>alert(1)</script>")).toBeUndefined();
    expect(safeExternalUrl("ftp://example.com/file")).toBeUndefined();
    expect(safeExternalUrl("not a url")).toBeUndefined();
  });

  it("preserves job source attribution labels", () => {
    expect(formatJobSourceLabel("jooble")).toBe("Jooble");
    expect(formatJobSourceLabel("Adzuna")).toBe("Adzuna");
    expect(formatJobSourceLabel("employer")).toBe("Employer-posted");
  });
});
