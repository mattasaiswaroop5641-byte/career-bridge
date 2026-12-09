import { Link, createFileRoute } from "@tanstack/react-router";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { BriefcaseBusiness, Edit3, Lock, Loader2, PlusCircle, WifiOff } from "lucide-react";
import { useEffect, useState } from "react";
import { EmployerNav } from "@/components/careerbridge/employer-nav";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { Button } from "@/components/ui/button";
import { apiErrorMessage } from "@/services/api-client";
import { employerApi } from "@/services/employer-api";

export const Route = createFileRoute("/employer/jobs/")({
  head: () => ({
    meta: [{ title: "My Job Postings | CareerBridge" }],
  }),
  component: EmployerJobsPage,
});

function EmployerJobsContent() {
  const queryClient = useQueryClient();
  const [ready, setReady] = useState(false);
  const [statusFilter, setStatusFilter] = useState("");
  const [actionError, setActionError] = useState<string | null>(null);

  useEffect(() => {
    setReady(true);
  }, []);

  const jobsQuery = useQuery({
    queryKey: ["employer-jobs", statusFilter],
    queryFn: () => employerApi.listJobs(statusFilter || undefined),
    enabled: ready,
    retry: false,
  });

  const handleClose = async (jobId: number) => {
    setActionError(null);
    try {
      await employerApi.closeJob(jobId);
      await queryClient.invalidateQueries({ queryKey: ["employer-jobs"] });
      await queryClient.invalidateQueries({ queryKey: ["employer-dashboard"] });
    } catch (err) {
      setActionError(apiErrorMessage(err));
    }
  };

  return (
    <div className="min-h-screen bg-background text-foreground">
      <EmployerNav active="jobs" />

      <main className="page-width content-section space-y-6">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div>
            <span className="section-eyebrow">VACANCY MANAGEMENT</span>
            <h1 className="text-2xl font-bold tracking-tight mt-1">My Job Postings</h1>
          </div>
          <div className="flex flex-wrap items-center gap-3">
            <select
              aria-label="Filter by moderation status"
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="border border-border rounded-md px-3 py-2 text-sm bg-background"
            >
              <option value="">All Statuses</option>
              <option value="pending">Pending</option>
              <option value="approved">Approved</option>
              <option value="rejected">Rejected</option>
            </select>
            <Button asChild>
              <Link to="/employer/jobs/new">
                <PlusCircle size={16} /> Post a Job
              </Link>
            </Button>
          </div>
        </div>

        {actionError && (
          <div
            role="alert"
            className="rounded-md border border-destructive/30 bg-destructive/5 px-3.5 py-2.5 text-sm text-destructive"
          >
            {actionError}
          </div>
        )}

        {!ready || jobsQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading your job listings…
          </div>
        ) : jobsQuery.isError ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load job postings</h2>
            <p>{apiErrorMessage(jobsQuery.error)}</p>
          </div>
        ) : (jobsQuery.data ?? []).length === 0 ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <BriefcaseBusiness size={26} />
            </span>
            <h2>No job postings found</h2>
            <p>Post a new vacancy to submit it for administrator moderation.</p>
            <Button asChild>
              <Link to="/employer/jobs/new">Post a Job</Link>
            </Button>
          </div>
        ) : (
          <div className="space-y-3">
            {(jobsQuery.data ?? []).map((job) => (
              <article
                key={job.id}
                className="job-card p-5 flex flex-wrap items-start justify-between gap-4"
              >
                <div className="space-y-1.5 max-w-2xl">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="source-badge capitalize">{job.moderation_status}</span>
                    <span className="text-xs px-2 py-0.5 rounded bg-secondary text-secondary-foreground capitalize">
                      {job.availability_status}
                    </span>
                    {job.category && (
                      <span className="text-xs text-muted-foreground">{job.category}</span>
                    )}
                  </div>
                  <h2 className="text-lg font-semibold">
                    <Link
                      to="/employer/jobs/$id"
                      params={{ id: String(job.id) }}
                      className="hover:text-primary"
                    >
                      {job.title}
                    </Link>
                  </h2>
                  <p className="text-xs text-muted-foreground">
                    {job.company_name} · {job.location} · {job.job_type} · {job.applicant_count}{" "}
                    applicants
                  </p>
                  {job.moderation_status === "rejected" && job.moderation_notes && (
                    <p className="text-xs text-destructive pt-1">
                      <strong>Rejection reason:</strong> {job.moderation_notes}
                    </p>
                  )}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                  <Button asChild variant="outline" size="sm">
                    <Link to="/employer/jobs/$id" params={{ id: String(job.id) }}>
                      <Edit3 size={14} />{" "}
                      {job.applicant_count > 0
                        ? `Review Applicants (${job.applicant_count}) & Edit`
                        : "View / Edit"}
                    </Link>
                  </Button>
                  {job.availability_status !== "closed" && (
                    <Button
                      variant="outline"
                      size="sm"
                      onClick={() => void handleClose(job.id)}
                    >
                      <Lock size={14} /> Close
                    </Button>
                  )}
                </div>
              </article>
            ))}
          </div>
        )}
      </main>
    </div>
  );
}

function EmployerJobsPage() {
  return (
    <ProtectedRoute allowedRoles={["employer"]}>
      <EmployerJobsContent />
    </ProtectedRoute>
  );
}
