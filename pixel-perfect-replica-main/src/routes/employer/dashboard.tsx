import { Link, createFileRoute } from "@tanstack/react-router";
import { useQuery } from "@tanstack/react-query";
import {
  ArrowRight,
  BriefcaseBusiness,
  CheckCircle2,
  Clock,
  Loader2,
  PlusCircle,
  Users,
  WifiOff,
  XCircle,
} from "lucide-react";
import { useEffect, useState } from "react";
import { EmployerNav } from "@/components/careerbridge/employer-nav";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { Button } from "@/components/ui/button";
import { apiErrorMessage } from "@/services/api-client";
import { employerApi } from "@/services/employer-api";

export const Route = createFileRoute("/employer/dashboard")({
  head: () => ({
    meta: [{ title: "Employer Dashboard | CareerBridge" }],
  }),
  component: EmployerDashboardPage,
});

function EmployerDashboardContent() {
  const [ready, setReady] = useState(false);

  useEffect(() => {
    setReady(true);
  }, []);

  const dashQuery = useQuery({
    queryKey: ["employer-dashboard"],
    queryFn: employerApi.getDashboard,
    enabled: ready,
    retry: false,
  });

  const data = dashQuery.data;

  return (
    <div className="min-h-screen bg-background text-foreground">
      <EmployerNav active="dashboard" />

      <main className="page-width content-section space-y-6">
        {!ready || dashQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading employer dashboard…
          </div>
        ) : dashQuery.isError || !data ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load employer dashboard</h2>
            <p>{apiErrorMessage(dashQuery.error)}</p>
            <Button variant="outline" onClick={() => void dashQuery.refetch()}>
              Try Again
            </Button>
          </div>
        ) : (
          <>
            <div className="job-card p-6 flex flex-wrap items-center justify-between gap-4">
              <div className="space-y-1">
                <span className="source-badge">Employer Portal</span>
                <h1 className="text-2xl font-bold tracking-tight pt-1">
                  {data.profile.company_name}
                </h1>
                <p className="text-sm text-muted-foreground">
                  {data.profile.email}
                  {data.profile.industry ? ` · ${data.profile.industry}` : ""}
                  {data.profile.location ? ` · ${data.profile.location}` : ""}
                </p>
              </div>
              <div className="flex flex-wrap gap-2">
                <Button asChild variant="outline">
                  <Link to="/employer/profile">Edit Company Profile</Link>
                </Button>
                <Button asChild>
                  <Link to="/employer/jobs/new">
                    <PlusCircle size={16} /> Post a Job
                  </Link>
                </Button>
              </div>
            </div>

            <div className="grid grid-cols-2 md:grid-cols-5 gap-4">
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <BriefcaseBusiness size={14} className="text-primary" /> Total Postings
                </span>
                <div className="text-2xl font-bold">{data.stats.total_jobs}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <Clock size={14} className="text-primary" /> Pending Review
                </span>
                <div className="text-2xl font-bold">{data.stats.pending_jobs}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <CheckCircle2 size={14} className="text-primary" /> Approved
                </span>
                <div className="text-2xl font-bold">{data.stats.approved_jobs}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <XCircle size={14} className="text-destructive" /> Rejected
                </span>
                <div className="text-2xl font-bold">{data.stats.rejected_jobs}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <Users size={14} className="text-primary" /> Total Applicants
                </span>
                <div className="text-2xl font-bold">{data.stats.total_applicants}</div>
              </div>
            </div>

            <section className="job-card p-5 space-y-4">
              <div className="flex items-center justify-between">
                <h2 className="text-lg font-semibold">Recent Job Postings</h2>
                <Button asChild variant="link" size="sm">
                  <Link to="/employer/jobs">
                    Manage all <ArrowRight size={14} />
                  </Link>
                </Button>
              </div>

              {data.recent_jobs.length === 0 ? (
                <div className="text-sm text-muted-foreground py-4">
                  You haven&apos;t posted any job vacancies yet.{" "}
                  <Link to="/employer/jobs/new" className="text-primary hover:underline">
                    Create your first posting
                  </Link>
                  .
                </div>
              ) : (
                <div className="divide-y divide-border">
                  {data.recent_jobs.map((job) => (
                    <div
                      key={job.id}
                      className="py-3 flex flex-wrap items-center justify-between gap-3"
                    >
                      <div className="space-y-0.5">
                        <Link
                          to="/employer/jobs/$id"
                          params={{ id: String(job.id) }}
                          className="font-medium hover:text-primary"
                        >
                          {job.title}
                        </Link>
                        <p className="text-xs text-muted-foreground">
                          {job.location} · {job.job_type} · {job.applicant_count} applicants
                        </p>
                        {job.moderation_status === "rejected" && job.moderation_notes && (
                          <p className="text-xs text-destructive">
                            Moderation note: {job.moderation_notes}
                          </p>
                        )}
                      </div>
                      <div className="flex items-center gap-2">
                        <span className="source-badge capitalize">{job.moderation_status}</span>
                        {job.availability_status === "closed" && (
                          <span className="text-xs px-2 py-0.5 rounded bg-secondary text-secondary-foreground">
                            Closed
                          </span>
                        )}
                        <Button asChild variant="outline" size="sm">
                          <Link to="/employer/jobs/$id" params={{ id: String(job.id) }}>
                            Manage
                          </Link>
                        </Button>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </section>
          </>
        )}
      </main>
    </div>
  );
}

function EmployerDashboardPage() {
  return (
    <ProtectedRoute allowedRoles={["employer"]}>
      <EmployerDashboardContent />
    </ProtectedRoute>
  );
}
