import { Link, createFileRoute } from "@tanstack/react-router";
import { useQuery } from "@tanstack/react-query";
import {
  ArrowRight,
  BriefcaseBusiness,
  CheckCircle2,
  Clock,
  Loader2,
  ShieldCheck,
  Users,
  WifiOff,
  XCircle,
} from "lucide-react";
import { useEffect, useState } from "react";
import { AdminNav } from "@/components/careerbridge/admin-nav";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";
import { apiErrorMessage } from "@/services/api-client";
import { adminApi } from "@/services/admin-api";

export const Route = createFileRoute("/admin/dashboard")({
  head: () => ({
    meta: [{ title: "Administrator Dashboard | CareerBridge" }],
  }),
  component: AdminDashboardPage,
});

function AdminDashboardContent() {
  const { user } = useAuth();
  const [ready, setReady] = useState(false);

  useEffect(() => {
    setReady(true);
  }, []);

  const dashQuery = useQuery({
    queryKey: ["admin-dashboard"],
    queryFn: adminApi.getDashboard,
    enabled: ready,
    retry: false,
  });

  const data = dashQuery.data;

  return (
    <div className="min-h-screen bg-background text-foreground">
      <AdminNav active="dashboard" />

      <main className="page-width content-section space-y-6">
        <div className="job-card p-6 flex flex-wrap items-center justify-between gap-4">
          <div className="space-y-1">
            <span className="source-badge">Administrator Portal</span>
            <h1 className="text-2xl font-bold tracking-tight pt-1">
              Platform Administration — {user?.name}
            </h1>
            <p className="text-sm text-muted-foreground">{user?.email}</p>
          </div>
          <Button asChild>
            <Link to="/admin/jobs">
              Review Moderation Queue <ArrowRight size={16} />
            </Link>
          </Button>
        </div>

        {!ready || dashQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading administrator dashboard…
          </div>
        ) : dashQuery.isError || !data ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load administrator dashboard</h2>
            <p>{apiErrorMessage(dashQuery.error)}</p>
            <Button variant="outline" onClick={() => void dashQuery.refetch()}>
              Try Again
            </Button>
          </div>
        ) : (
          <>
            <div className="grid grid-cols-2 md:grid-cols-5 gap-4">
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <Clock size={14} className="text-primary" /> Pending Jobs
                </span>
                <div className="text-2xl font-bold">{data.stats.pending_jobs}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <CheckCircle2 size={14} className="text-primary" /> Approved Jobs
                </span>
                <div className="text-2xl font-bold">{data.stats.approved_jobs}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <XCircle size={14} className="text-destructive" /> Rejected Jobs
                </span>
                <div className="text-2xl font-bold">{data.stats.rejected_jobs}</div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <Users size={14} className="text-primary" /> Active Users
                </span>
                <div className="text-2xl font-bold">
                  {data.stats.active_students + data.stats.active_employers}
                </div>
              </div>
              <div className="job-card p-4 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <BriefcaseBusiness size={14} className="text-primary" /> Applications
                </span>
                <div className="text-2xl font-bold">{data.stats.total_applications}</div>
              </div>
            </div>

            <section className="job-card p-5 space-y-4">
              <div className="flex items-center justify-between">
                <h2 className="text-lg font-semibold">Recent Moderation Activity</h2>
                <Button asChild variant="link" size="sm">
                  <Link to="/admin/jobs">
                    Open Moderation Queue <ArrowRight size={14} />
                  </Link>
                </Button>
              </div>

              {data.recent_activity.length === 0 ? (
                <p className="text-sm text-muted-foreground py-3">
                  No moderation actions have been recorded yet.
                </p>
              ) : (
                <div className="divide-y divide-border">
                  {data.recent_activity.map((entry) => (
                    <div
                      key={entry.id}
                      className="py-3 flex flex-wrap items-center justify-between gap-2 text-sm"
                    >
                      <div>
                        <span className="font-medium capitalize">
                          {entry.action.replace("_", " ")}
                        </span>{" "}
                        · {entry.target_type} #{entry.target_id} by{" "}
                        <span className="text-muted-foreground">{entry.admin_name}</span>
                      </div>
                      <span className="text-xs text-muted-foreground">{entry.created_at}</span>
                    </div>
                  ))}
                </div>
              )}
            </section>
          </>
        )}

        <div className="text-xs text-muted-foreground flex items-center gap-1.5">
          <ShieldCheck size={14} />
          Authenticated via server-side PHP session (<code>role: admin</code>).
        </div>
      </main>
    </div>
  );
}

function AdminDashboardPage() {
  return (
    <ProtectedRoute allowedRoles={["admin"]}>
      <AdminDashboardContent />
    </ProtectedRoute>
  );
}
