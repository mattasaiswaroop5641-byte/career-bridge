import { Link, createFileRoute } from "@tanstack/react-router";
import { useQuery } from "@tanstack/react-query";
import { ArrowRight, BriefcaseBusiness, Loader2, WifiOff } from "lucide-react";
import { useEffect, useState } from "react";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { StudentNav } from "@/components/careerbridge/student-nav";
import { MatchScoreBadge } from "@/components/MatchScoreCard";
import { Button } from "@/components/ui/button";
import { apiErrorMessage } from "@/services/api-client";
import { studentApi } from "@/services/student-api";

export const Route = createFileRoute("/student/applications/")({
  head: () => ({
    meta: [{ title: "My Applications | CareerBridge" }],
  }),
  component: StudentApplicationsPage,
});

const STATUS_OPTIONS = [
  { value: "", label: "All Statuses" },
  { value: "submitted", label: "Submitted" },
  { value: "reviewed", label: "Reviewed" },
  { value: "shortlisted", label: "Shortlisted" },
  { value: "rejected", label: "Rejected" },
];

function StudentApplicationsContent() {
  const [ready, setReady] = useState(false);
  const [statusFilter, setStatusFilter] = useState("");

  useEffect(() => {
    setReady(true);
  }, []);

  const appsQuery = useQuery({
    queryKey: ["student-applications", statusFilter],
    queryFn: () => studentApi.getApplications(statusFilter || undefined),
    enabled: ready,
    retry: false,
  });

  return (
    <div className="min-h-screen bg-background text-foreground">
      <StudentNav active="applications" />

      <main className="page-width content-section space-y-6">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div>
            <span className="section-eyebrow">APPLICATION TRACKER</span>
            <h1 className="text-2xl font-bold tracking-tight mt-1">My Applications</h1>
          </div>
          <select
            aria-label="Filter applications by status"
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="border border-border rounded-md px-3 py-2 text-sm bg-background"
          >
            {STATUS_OPTIONS.map((opt) => (
              <option key={opt.value} value={opt.value}>
                {opt.label}
              </option>
            ))}
          </select>
        </div>

        {!ready || appsQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading applications…
          </div>
        ) : appsQuery.isError ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load applications</h2>
            <p>{apiErrorMessage(appsQuery.error)}</p>
            <Button variant="outline" onClick={() => void appsQuery.refetch()}>
              Try Again
            </Button>
          </div>
        ) : (appsQuery.data ?? []).length === 0 ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <BriefcaseBusiness size={26} />
            </span>
            <h2>No applications found</h2>
            <p>
              {statusFilter
                ? "No applications match the selected status."
                : "Apply to employer-posted vacancies inside CareerBridge to track them here."}
            </p>
            <Button asChild variant="outline">
              <Link to="/jobs">Browse Vacancies</Link>
            </Button>
          </div>
        ) : (
          <div className="space-y-3">
            {(appsQuery.data ?? []).map((app) => (
              <article
                key={app.id}
                className="job-card p-5 flex flex-wrap items-center justify-between gap-4"
              >
                <div className="space-y-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="source-badge capitalize">{app.status}</span>
                    <MatchScoreBadge score={app.match_score} />
                    {app.status === "shortlisted" && (
                      <span className="inline-flex items-center rounded-full border border-primary/30 bg-primary/10 px-2.5 py-0.5 text-xs font-semibold text-primary">
                        Interview Chat Open
                      </span>
                    )}
                    <span className="text-xs text-muted-foreground">Applied {app.created_at}</span>
                  </div>
                  <h2 className="text-base font-semibold">
                    <Link
                      to="/student/applications/$id"
                      params={{ id: String(app.id) }}
                      className="hover:text-primary"
                    >
                      {app.job_title}
                    </Link>
                  </h2>
                  <p className="text-xs text-muted-foreground">
                    {app.company_name} · {app.location} · {app.job_type}
                  </p>
                </div>
                <Button asChild variant="outline" size="sm">
                  <Link to="/student/applications/$id" params={{ id: String(app.id) }}>
                    View Application <ArrowRight size={14} />
                  </Link>
                </Button>
              </article>
            ))}
          </div>
        )}
      </main>
    </div>
  );
}

function StudentApplicationsPage() {
  return (
    <ProtectedRoute allowedRoles={["student"]}>
      <StudentApplicationsContent />
    </ProtectedRoute>
  );
}
