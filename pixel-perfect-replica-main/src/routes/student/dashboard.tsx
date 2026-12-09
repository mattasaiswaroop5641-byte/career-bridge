import { Link, createFileRoute } from "@tanstack/react-router";
import { useQuery } from "@tanstack/react-query";
import {
  ArrowRight,
  Bookmark,
  BriefcaseBusiness,
  CheckCircle2,
  Clock,
  Eye,
  FileText,
  Loader2,
  UserCheck,
  WifiOff,
  XCircle,
} from "lucide-react";
import { useEffect, useState } from "react";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { StudentNav } from "@/components/careerbridge/student-nav";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";
import { apiErrorMessage } from "@/services/api-client";
import { studentApi } from "@/services/student-api";

export const Route = createFileRoute("/student/dashboard")({
  head: () => ({
    meta: [{ title: "Student Dashboard | CareerBridge" }],
  }),
  component: StudentDashboardPage,
});

function StudentDashboardContent() {
  const { user } = useAuth();
  const [ready, setReady] = useState(false);

  useEffect(() => {
    setReady(true);
  }, []);

  const dashboardQuery = useQuery({
    queryKey: ["student-dashboard"],
    queryFn: studentApi.getDashboard,
    enabled: ready,
    retry: false,
  });

  const data = dashboardQuery.data;

  return (
    <div className="min-h-screen bg-background text-foreground">
      <StudentNav active="dashboard" />

      <main className="page-width content-section space-y-6">
        <div className="job-card p-6 flex flex-wrap items-center justify-between gap-4">
          <div className="space-y-1">
            <span className="source-badge">Job Seeker Portal</span>
            <h1 className="text-2xl font-bold tracking-tight pt-1">Welcome, {user?.name}</h1>
            <p className="text-sm text-muted-foreground">{user?.email}</p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button asChild variant="outline">
              <Link to="/student/profile">Edit Profile</Link>
            </Button>
            <Button asChild>
              <Link to="/jobs">
                <BriefcaseBusiness size={16} /> Find Opportunities
              </Link>
            </Button>
          </div>
        </div>

        {!ready || dashboardQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading your dashboard…
          </div>
        ) : dashboardQuery.isError || !data ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load student dashboard</h2>
            <p>{apiErrorMessage(dashboardQuery.error)}</p>
            <Button variant="outline" onClick={() => void dashboardQuery.refetch()}>
              Try Again
            </Button>
          </div>
        ) : (
          <>
            {/* Real MySQL Dashboard Statistics */}
            <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <BriefcaseBusiness size={14} className="text-primary" /> Total Applications
                </span>
                <div className="text-2xl font-bold">{data.stats.total_applications}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <Clock size={14} className="text-primary" /> Pending (Submitted)
                </span>
                <div className="text-2xl font-bold">{data.stats.pending_applications}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <Eye size={14} className="text-primary" /> Reviewing
                </span>
                <div className="text-2xl font-bold">{data.stats.reviewing_applications}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <CheckCircle2 size={14} className="text-primary" /> Shortlisted
                </span>
                <div className="text-2xl font-bold">{data.stats.shortlisted_applications}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <XCircle size={14} className="text-destructive" /> Rejected
                </span>
                <div className="text-2xl font-bold">{data.stats.rejected_applications}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <Bookmark size={14} className="text-primary" /> Saved Jobs
                </span>
                <div className="text-2xl font-bold">{data.stats.saved_jobs}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <FileText size={14} className="text-primary" /> Uploaded Resumes
                </span>
                <div className="text-2xl font-bold">{data.stats.resumes_count}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <UserCheck size={14} className="text-primary" /> Profile Completion
                </span>
                <div className="text-2xl font-bold">{data.stats.profile_completion}%</div>
              </div>
            </div>

            {/* Profile Completion Bar */}
            <div className="job-card p-5 space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-semibold">Profile Completion</h2>
                <span className="text-sm font-semibold text-primary">
                  {data.profile_completion.percentage}%
                </span>
              </div>
              <div className="w-full h-2.5 rounded-full bg-secondary overflow-hidden">
                <div
                  className="h-full bg-primary transition-all duration-700 ease-out"
                  style={{ width: `${data.profile_completion.percentage}%` }}
                />
              </div>
              {data.profile_completion.missing.length > 0 ? (
                <p className="text-xs text-muted-foreground">
                  Missing to reach 100%: {data.profile_completion.missing.join(", ")}.
                </p>
              ) : (
                <p className="text-xs text-muted-foreground">
                  Your profile and resume are complete!
                </p>
              )}
            </div>

            {/* Recent Applications */}
            <section className="job-card p-5 space-y-4">
              <div className="flex items-center justify-between">
                <h2 className="text-lg font-semibold">Recent Applications</h2>
                <Button asChild variant="link" size="sm">
                  <Link to="/student/applications">
                    View all <ArrowRight size={14} />
                  </Link>
                </Button>
              </div>

              {data.recent_applications.length === 0 ? (
                <div className="text-sm text-muted-foreground py-4">
                  You have not applied to any employer-posted jobs yet.{" "}
                  <Link to="/jobs" className="text-primary hover:underline">
                    Browse vacancies
                  </Link>
                  .
                </div>
              ) : (
                <div className="divide-y divide-border">
                  {data.recent_applications.map((app) => (
                    <div
                      key={app.id}
                      className="py-3 flex flex-wrap items-center justify-between gap-3"
                    >
                      <div>
                        <Link
                          to="/student/applications/$id"
                          params={{ id: String(app.id) }}
                          className="font-medium hover:text-primary"
                        >
                          {app.job_title}
                        </Link>
                        <p className="text-xs text-muted-foreground">
                          {app.company_name} · {app.location}
                        </p>
                      </div>
                      <div className="flex items-center gap-3">
                        {app.match_score !== null && app.match_score !== undefined && (
                          <span className="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                            {app.match_score}% Match
                          </span>
                        )}
                        <span className="source-badge capitalize">{app.status}</span>
                        {app.status === "shortlisted" && (
                          <span className="inline-flex items-center rounded-full border border-primary/30 bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary">
                            Interview Chat
                          </span>
                        )}
                        <Button asChild variant="outline" size="sm">
                          <Link
                            to="/student/applications/$id"
                            params={{ id: String(app.id) }}
                          >
                            Details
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

function StudentDashboardPage() {
  return (
    <ProtectedRoute allowedRoles={["student"]}>
      <StudentDashboardContent />
    </ProtectedRoute>
  );
}
