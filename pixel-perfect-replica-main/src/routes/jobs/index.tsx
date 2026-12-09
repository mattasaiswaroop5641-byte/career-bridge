import { Link, createFileRoute } from "@tanstack/react-router";
import { useQuery } from "@tanstack/react-query";
import {
  ArrowLeft,
  ChevronLeft,
  ChevronRight,
  MapPin,
  RotateCcw,
  Search,
  SearchX,
  ShieldCheck,
  WifiOff,
} from "lucide-react";
import { useEffect, useState } from "react";
import { Brand } from "@/components/careerbridge/brand";
import { ThemeToggle } from "@/components/careerbridge/theme-toggle";
import { JobCard } from "@/components/careerbridge/job-card";
import { Button } from "@/components/ui/button";
import { apiErrorMessage, publicApi } from "@/services/public-api";
import type { JobSearch } from "@/types/careerbridge";

interface JobsRouteSearch {
  keyword?: string | undefined;
  location?: string | undefined;
  category?: string | undefined;
  job_type?: string | undefined;
  source?: string | undefined;
  salary_min?: number | undefined;
  sort?: "newest" | "oldest" | "salary_desc" | "salary_asc" | undefined;
  page?: number | undefined;
}

const JOB_TYPE_OPTIONS = [
  { value: "", label: "All Job Types" },
  { value: "full-time", label: "Full-time" },
  { value: "part-time", label: "Part-time" },
  { value: "internship", label: "Internship" },
  { value: "contract", label: "Contract" },
  { value: "remote", label: "Remote" },
  { value: "freelance", label: "Freelance" },
];

const SOURCE_OPTIONS = [
  { value: "", label: "All Sources" },
  { value: "employer", label: "Employer-posted" },
  { value: "jooble", label: "Jooble" },
  { value: "adzuna", label: "Adzuna" },
];

const SORT_OPTIONS = [
  { value: "newest", label: "Newest first" },
  { value: "oldest", label: "Oldest first" },
  { value: "salary_desc", label: "Highest salary" },
  { value: "salary_asc", label: "Lowest salary" },
] as const;

export const Route = createFileRoute("/jobs/")({
  validateSearch: (search: Record<string, unknown>): JobsRouteSearch => {
    const rawPage = Number(search["page"]);
    const rawSalary = search["salary_min"];
    const parsedSalary =
      rawSalary !== undefined && rawSalary !== "" && !Number.isNaN(Number(rawSalary))
        ? Math.max(0, Number(rawSalary))
        : undefined;
    const rawSort = typeof search["sort"] === "string" ? search["sort"] : undefined;
    const validSort =
      rawSort === "newest" ||
      rawSort === "oldest" ||
      rawSort === "salary_desc" ||
      rawSort === "salary_asc"
        ? rawSort
        : undefined;

    return {
      keyword: typeof search["keyword"] === "string" ? search["keyword"] : undefined,
      location: typeof search["location"] === "string" ? search["location"] : undefined,
      category: typeof search["category"] === "string" ? search["category"] : undefined,
      job_type: typeof search["job_type"] === "string" ? search["job_type"] : undefined,
      source: typeof search["source"] === "string" ? search["source"] : undefined,
      salary_min: parsedSalary,
      sort: validSort,
      page: Number.isInteger(rawPage) && rawPage >= 1 ? rawPage : 1,
    };
  },
  head: () => ({
    meta: [{ title: "Browse Jobs | CareerBridge" }],
  }),
  component: JobsDirectoryPage,
});

function JobsDirectoryPage() {
  const search = Route.useSearch();
  const navigate = Route.useNavigate();
  const [ready, setReady] = useState(false);

  const [keywordInput, setKeywordInput] = useState(search.keyword ?? "");
  const [locationInput, setLocationInput] = useState(search.location ?? "");
  const [salaryInput, setSalaryInput] = useState(
    search.salary_min !== undefined ? String(search.salary_min) : "",
  );

  useEffect(() => {
    setReady(true);
  }, []);

  useEffect(() => {
    setKeywordInput(search.keyword ?? "");
    setLocationInput(search.location ?? "");
    setSalaryInput(search.salary_min !== undefined ? String(search.salary_min) : "");
  }, [search.keyword, search.location, search.salary_min]);

  const queryParams: JobSearch = {
    keyword: search.keyword,
    location: search.location,
    category: search.category,
    job_type: search.job_type,
    source: search.source,
    salary_min: search.salary_min,
    sort: search.sort ?? "newest",
    page: search.page ?? 1,
    per_page: 9,
  };

  const jobsQuery = useQuery({
    queryKey: ["jobs-directory", queryParams],
    queryFn: () => publicApi.search(queryParams),
    enabled: ready,
    retry: false,
  });

  const categoriesQuery = useQuery({
    queryKey: ["jobs-categories"],
    queryFn: publicApi.categories,
    enabled: ready,
    retry: false,
  });

  const updateFilters = (patch: Partial<JobsRouteSearch>) => {
    void navigate({
      search: (prev) => ({
        ...prev,
        ...patch,
        page: patch.page ?? 1,
      }),
    });
  };

  const resetFilters = () => {
    setKeywordInput("");
    setLocationInput("");
    setSalaryInput("");
    void navigate({ search: { page: 1 } });
  };

  const items = jobsQuery.data?.items ?? [];
  const pagination = jobsQuery.data?.pagination;
  const hasActiveFilters = Boolean(
    search.keyword ||
      search.location ||
      search.category ||
      search.job_type ||
      search.source ||
      search.salary_min !== undefined,
  );

  return (
    <div className="min-h-screen bg-background text-foreground">
      <header className="site-header">
        <div className="page-width header-inner">
          <Link to="/" aria-label="CareerBridge home">
            <Brand />
          </Link>
          <div className="header-actions">
            <ThemeToggle />
            <Button asChild variant="ghost">
              <Link to="/">
                <ArrowLeft /> Home
              </Link>
            </Button>
          </div>
        </div>
      </header>

      <main className="page-width content-section space-y-6">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div>
            <span className="section-eyebrow">JOB DIRECTORY</span>
            <h1 className="text-3xl font-bold tracking-tight mt-1">Explore Opportunities</h1>
            <p className="text-sm text-muted-foreground mt-1">
              Search approved employer vacancies and external listings with verified source badges.
            </p>
          </div>
          {pagination && (
            <span className="text-sm text-muted-foreground">
              {pagination.total} {pagination.total === 1 ? "vacancy" : "vacancies"} found
            </span>
          )}
        </div>

        {/* Search & Filter Controls */}
        <form
          className="job-card p-5 space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            const trimmedSalary = salaryInput.trim();
            updateFilters({
              keyword: keywordInput.trim() || undefined,
              location: locationInput.trim() || undefined,
              salary_min:
                trimmedSalary !== "" && !Number.isNaN(Number(trimmedSalary))
                  ? Math.max(0, Number(trimmedSalary))
                  : undefined,
              page: 1,
            });
          }}
        >
          <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
            <label className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
              <Search size={16} className="text-muted-foreground" />
              <input
                value={keywordInput}
                onChange={(e) => setKeywordInput(e.target.value)}
                placeholder="Job title, skill, or company"
                className="w-full bg-transparent text-sm outline-none"
                aria-label="Keyword search"
              />
            </label>

            <label className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
              <MapPin size={16} className="text-muted-foreground" />
              <input
                value={locationInput}
                onChange={(e) => setLocationInput(e.target.value)}
                placeholder="City or Remote"
                className="w-full bg-transparent text-sm outline-none"
                aria-label="Location filter"
              />
            </label>

            <div className="flex gap-2">
              <Button type="submit" className="flex-1">
                <Search size={16} /> Apply Filters
              </Button>
              <Button type="button" variant="outline" onClick={resetFilters} title="Reset filters">
                <RotateCcw size={16} />
              </Button>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <select
              aria-label="Filter by category"
              value={search.category ?? ""}
              onChange={(e) => updateFilters({ category: e.target.value || undefined })}
              className="border border-border rounded-md px-3 py-2 text-sm bg-background"
            >
              <option value="">All Categories</option>
              {(categoriesQuery.data ?? []).map((cat) => (
                <option key={cat.id} value={cat.slug || cat.name}>
                  {cat.name}
                </option>
              ))}
            </select>

            <select
              aria-label="Filter by job type"
              value={search.job_type ?? ""}
              onChange={(e) => updateFilters({ job_type: e.target.value || undefined })}
              className="border border-border rounded-md px-3 py-2 text-sm bg-background"
            >
              {JOB_TYPE_OPTIONS.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.label}
                </option>
              ))}
            </select>

            <select
              aria-label="Filter by source"
              value={search.source ?? ""}
              onChange={(e) => updateFilters({ source: e.target.value || undefined })}
              className="border border-border rounded-md px-3 py-2 text-sm bg-background"
            >
              {SOURCE_OPTIONS.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.label}
                </option>
              ))}
            </select>

            <input
              type="number"
              min={0}
              value={salaryInput}
              onChange={(e) => setSalaryInput(e.target.value)}
              placeholder="Min salary"
              aria-label="Minimum salary"
              className="border border-border rounded-md px-3 py-2 text-sm bg-background"
            />

            <select
              aria-label="Sort jobs"
              value={search.sort ?? "newest"}
              onChange={(e) =>
                updateFilters({
                  sort: e.target.value as JobsRouteSearch["sort"],
                })
              }
              className="border border-border rounded-md px-3 py-2 text-sm bg-background"
            >
              {SORT_OPTIONS.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.label}
                </option>
              ))}
            </select>
          </div>
        </form>

        {/* Results Grid */}
        {!ready || jobsQuery.isFetching ? (
          <div className="job-grid" aria-label="Loading job listings">
            {[1, 2, 3, 4, 5, 6].map((n) => (
              <div className="job-skeleton" key={n}>
                <span />
                <span />
                <span />
              </div>
            ))}
          </div>
        ) : jobsQuery.isError ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load job listings</h2>
            <p>{apiErrorMessage(jobsQuery.error)}</p>
            <Button variant="outline" onClick={() => void jobsQuery.refetch()}>
              Try again
            </Button>
          </div>
        ) : items.length === 0 ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <SearchX size={27} />
            </span>
            <h2>
              {hasActiveFilters
                ? "No matching opportunities yet"
                : "No approved jobs are currently available"}
            </h2>
            <p>
              {hasActiveFilters
                ? "Try adjusting your search keywords, location, or filters."
                : "Once employers post vacancies and administrators approve them, they will appear here."}
            </p>
            {hasActiveFilters && (
              <Button variant="outline" onClick={resetFilters}>
                Clear filters
              </Button>
            )}
          </div>
        ) : (
          <>
            <div
              className="job-grid cb-animate-in"
              key={`${search.keyword ?? ""}|${search.location ?? ""}|${search.category ?? ""}|${search.page ?? 1}`}
            >
              {items.map((job, idx) => (
                <JobCard key={job.id} job={job} index={idx} />
              ))}
            </div>

            {pagination && pagination.total_pages > 1 && (
              <nav
                className="flex items-center justify-between border-t border-border pt-4"
                aria-label="Jobs pagination"
              >
                <Button
                  variant="outline"
                  disabled={pagination.current_page <= 1}
                  onClick={() => updateFilters({ page: pagination.current_page - 1 })}
                >
                  <ChevronLeft size={16} /> Previous
                </Button>
                <span className="text-sm text-muted-foreground">
                  Page {pagination.current_page} of {pagination.total_pages}
                </span>
                <Button
                  variant="outline"
                  disabled={pagination.current_page >= pagination.total_pages}
                  onClick={() => updateFilters({ page: pagination.current_page + 1 })}
                >
                  Next <ChevronRight size={16} />
                </Button>
              </nav>
            )}
          </>
        )}

        <div className="source-note">
          <ShieldCheck size={14} />
          Job sources are clearly identified. Click any card to view full details before applying.
        </div>
      </main>
    </div>
  );
}
