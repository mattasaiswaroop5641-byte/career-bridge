import type { Job } from "@/types/careerbridge";

export type NormalizedJobSource = "jooble" | "adzuna" | "employer";

export type JobApplicationAction =
  | {
      kind: "external";
      url: string;
      providerLabel: "Jooble" | "Adzuna";
      label: string;
      target: "_blank";
      rel: "noopener noreferrer nofollow";
    }
  | {
      kind: "internal";
      jobId: string | number;
      label: string;
    }
  | {
      kind: "unavailable";
      providerLabel: "Jooble" | "Adzuna";
      reason: string;
    };

const PROVIDER_HOMEPAGE_HOSTS = new Set([
  "jooble.org",
  "in.jooble.org",
  "www.jooble.org",
  "adzuna.in",
  "www.adzuna.in",
  "adzuna.com",
  "www.adzuna.com",
]);

export function normalizeJobSource(source?: string | null): NormalizedJobSource {
  const value = (source ?? "").trim().toLowerCase();
  if (value === "jooble") return "jooble";
  if (value === "adzuna") return "adzuna";
  return "employer";
}

export function formatJobSourceLabel(source?: string | null): "Jooble" | "Adzuna" | "Employer-posted" {
  const normalized = normalizeJobSource(source);
  if (normalized === "jooble") return "Jooble";
  if (normalized === "adzuna") return "Adzuna";
  return "Employer-posted";
}

function isGenericProviderHomepage(parsed: URL): boolean {
  const host = parsed.hostname.toLowerCase();
  if (!PROVIDER_HOMEPAGE_HOSTS.has(host)) {
    return false;
  }

  const trimmedPath = parsed.pathname.replace(/\/+$/, "");
  return trimmedPath === "" && parsed.search === "";
}

/**
 * Validate external application URLs strictly:
 * - Only http: and https: protocols are allowed.
 * - Rejects malformed URLs, script/data URIs, and bare Jooble/Adzuna homepages.
 * - Never fabricates a fallback URL.
 */
export function validateExternalApplicationUrl(url?: string | null): string | undefined {
  if (!url) return undefined;
  const trimmed = url.trim();
  if (!trimmed) return undefined;

  try {
    const parsed = new URL(trimmed);
    if (!["https:", "http:"].includes(parsed.protocol)) {
      return undefined;
    }
    if (!parsed.hostname) {
      return undefined;
    }
    if (isGenericProviderHomepage(parsed)) {
      return undefined;
    }
    return parsed.href;
  } catch {
    return undefined;
  }
}

/**
 * Determine how Apply Now behaves on the CareerBridge Job Details page:
 * - Jooble & Adzuna jobs redirect externally in a new tab only to their validated original URL.
 * - Employer-posted jobs keep the application flow inside CareerBridge.
 */
export function resolveJobApplicationAction(
  job: Pick<Job, "id" | "source" | "apply_url" | "external_url">,
): JobApplicationAction {
  const normalized = normalizeJobSource(job.source);

  if (normalized === "employer") {
    return {
      kind: "internal",
      jobId: job.id,
      label: "Apply Now",
    };
  }

  const providerLabel = normalized === "jooble" ? "Jooble" : "Adzuna";
  const rawExternalUrl = job.apply_url ?? job.external_url;
  const validatedUrl = validateExternalApplicationUrl(rawExternalUrl);

  if (!validatedUrl) {
    return {
      kind: "unavailable",
      providerLabel,
      reason: `Original ${providerLabel} application link is unavailable or invalid.`,
    };
  }

  return {
    kind: "external",
    url: validatedUrl,
    providerLabel,
    label: "Apply Now",
    target: "_blank",
    rel: "noopener noreferrer nofollow",
  };
}
