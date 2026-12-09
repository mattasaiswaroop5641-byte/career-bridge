import { Link, createFileRoute } from "@tanstack/react-router";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { AlertCircle, ArrowRight, Bookmark, Loader2, Trash2, WifiOff } from "lucide-react";
import { useEffect, useState } from "react";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { StudentNav } from "@/components/careerbridge/student-nav";
import { Button } from "@/components/ui/button";
import { formatJobSourceLabel } from "@/lib/job-navigation";
import { apiErrorMessage } from "@/services/api-client";
import { studentApi } from "@/services/student-api";

export const Route = createFileRoute("/student/saved-jobs")({
  head: () => ({
    meta: [{ title: "Saved Jobs | CareerBridge" }],
  }),
  component: StudentSavedJobsPage,
});

function StudentSavedJobsContent() {
  const queryClient = useQueryClient();
  const [ready, setReady] = useState(false);
  const [actionError, setActionError] = useState<string | null>(null);

  useEffect(() => {
    setReady(true);
  }, []);

  const savedQuery = useQuery({
    queryKey: ["student-saved-jobs"],
    queryFn: studentApi.getSavedJobs,
    enabled: ready,
    retry: false,
  });

  const handleUnsave = async (jobId: number) => {
    setActionError(null);
    try {
      await studentApi.unsaveJob(jobId);
      await queryClient.invalidateQueries({ queryKey: ["student-saved-jobs"] });
      await queryClient.invalidateQueries({ queryKey: ["student-dashboard"] });
    } catch (err) {
      setActionError(apiErrorMessage(err));
    }
  };

  return (
    <div className="min-h-screen bg-background text-foreground">
      <StudentNav active="saved-jobs" />

      <main className="page-width content-section space-y-6">
        <div>
          <span className="section-eyebrow">WISHLIST</span>
          <h1 className="text-2xl font-bold tracking-tight mt-1">Saved Jobs</h1>
        </div>

        {actionError && (
          <div
            role="alert"
            className="rounded-md border border-destructive/30 bg-destructive/5 px-3.5 py-2.5 text-sm text-destructive"
          >
            {actionError}
          </div>
        )}

        {!ready || savedQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading saved jobs…
          </div>
        ) : savedQuery.isError ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load saved jobs</h2>
            <p>{apiErrorMessage(savedQuery.error)}</p>
            <Button variant="outline" onClick={() => void savedQuery.refetch()}>
              Try Again
            </Button>
          </div>
        ) : (savedQuery.data ?? []).length === 0 ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <Bookmark size={26} />
            </span>
            <h2>No saved jobs yet</h2>
            <p>Save jobs from the Job Details page to revisit or apply later.</p>
            <Button asChild variant="outline">
              <Link to="/jobs">Browse Vacancies</Link>
            </Button>
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {(savedQuery.data ?? []).map((item) => (
              <article key={item.saved_id} className="job-card p-5 flex flex-col justify-between">
                <div className="space-y-2">
                  <div className="flex items-center justify-between gap-2">
                    <span className="source-badge">{formatJobSourceLabel(item.source)}</span>
                    {!item.is_available && (
                      <span className="text-xs text-destructive inline-flex items-center gap-1">
                        <AlertCircle size={13} /> Closed / Expired
                      </span>
                    )}
                  </div>
                  <h2 className="text-base font-semibold">{item.title}</h2>
                  <p className="text-xs text-muted-foreground">
                    {item.company_name} · {item.location}
                  </p>
                </div>
                <div className="flex items-center justify-between gap-2 pt-4 mt-4 border-t border-border">
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => void handleUnsave(item.id)}
                    aria-label={`Remove ${item.title} from saved jobs`}
                  >
                    <Trash2 size={14} /> Unsave
                  </Button>
                  {item.is_available ? (
                    <Button asChild size="sm" variant="link">
                      <Link to="/jobs/$id" params={{ id: String(item.id) }}>
                        View Details <ArrowRight size={14} />
                      </Link>
                    </Button>
                  ) : (
                    <span className="text-xs text-muted-foreground">Unavailable</span>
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

function StudentSavedJobsPage() {
  return (
    <ProtectedRoute allowedRoles={["student"]}>
      <StudentSavedJobsContent />
    </ProtectedRoute>
  );
}
