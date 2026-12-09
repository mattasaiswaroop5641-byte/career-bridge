import { Link, createFileRoute } from "@tanstack/react-router";
import { useQuery } from "@tanstack/react-query";
import {
  ArrowLeft,
  Building2,
  Clock,
  FileText,
  Loader2,
  MapPin,
  WifiOff,
} from "lucide-react";
import { useEffect, useState } from "react";
import { InterviewChatWindow } from "@/components/careerbridge/interview-chat-window";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { StudentNav } from "@/components/careerbridge/student-nav";
import { MatchScoreBreakdown } from "@/components/MatchScoreCard";
import { Button } from "@/components/ui/button";
import { apiErrorMessage } from "@/services/api-client";
import { studentApi } from "@/services/student-api";

export const Route = createFileRoute("/student/applications/$id")({
  head: () => ({
    meta: [{ title: "Application Details | CareerBridge" }],
  }),
  component: StudentApplicationDetailPage,
});

function StudentApplicationDetailContent() {
  const { id } = Route.useParams();
  const [ready, setReady] = useState(false);

  useEffect(() => {
    setReady(true);
  }, []);

  const appQuery = useQuery({
    queryKey: ["student-application", id],
    queryFn: () => studentApi.getApplicationDetails(id),
    enabled: ready && Boolean(id),
    retry: false,
  });

  const app = appQuery.data;

  return (
    <div className="min-h-screen bg-background text-foreground">
      <StudentNav active="applications" />

      <main className="page-width content-section space-y-6">
        <Button asChild variant="ghost" size="sm">
          <Link to="/student/applications">
            <ArrowLeft size={15} /> Back to Applications
          </Link>
        </Button>

        {!ready || appQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading application details…
          </div>
        ) : appQuery.isError || !app ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load application</h2>
            <p>{apiErrorMessage(appQuery.error)}</p>
            <Button asChild variant="outline">
              <Link to="/student/applications">Return to Applications</Link>
            </Button>
          </div>
        ) : (
          <article className="job-card max-w-3xl p-6 md:p-8 space-y-5">
            <div className="flex flex-wrap items-start justify-between gap-4 border-b border-border pb-5">
              <div className="space-y-1.5">
                <span className="source-badge capitalize">Status: {app.status}</span>
                <h1 className="text-2xl font-bold tracking-tight pt-1">{app.job_title}</h1>
                <div className="flex flex-wrap gap-4 text-sm text-muted-foreground">
                  <span className="inline-flex items-center gap-1.5">
                    <Building2 size={15} /> {app.company_name}
                  </span>
                  <span className="inline-flex items-center gap-1.5">
                    <MapPin size={15} /> {app.location}
                  </span>
                </div>
              </div>
              <Button asChild variant="outline" size="sm">
                <Link to="/jobs/$id" params={{ id: String(app.job_id) }}>
                  View Job Posting
                </Link>
              </Button>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
              <div className="p-3 rounded-md bg-secondary/30 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <Clock size={13} /> Submitted On
                </span>
                <div className="font-medium">{app.created_at}</div>
              </div>
              <div className="p-3 rounded-md bg-secondary/30 space-y-1">
                <span className="text-xs text-muted-foreground flex items-center gap-1">
                  <FileText size={13} /> Attached Resume
                </span>
                <div className="font-medium">{app.resume_filename || "Resume removed"}</div>
              </div>
            </div>

            {app.reviewed_at && (
              <p className="text-xs text-muted-foreground">Last reviewed on: {app.reviewed_at}</p>
            )}

            <MatchScoreBreakdown score={app.match_score} details={app.match_details} />

            <section className="space-y-2">
              <h2 className="text-base font-semibold">Cover Letter</h2>
              <p className="text-sm text-muted-foreground whitespace-pre-line">
                {app.cover_letter || "No cover letter was included with this application."}
              </p>
            </section>

            {app.status === "shortlisted" && (
              <section className="space-y-3 pt-2 border-t border-border">
                <h2 className="text-base font-semibold">Online Interview Chat</h2>
                <InterviewChatWindow applicationId={app.id} role="student" embedded />
              </section>
            )}
          </article>
        )}
      </main>
    </div>
  );
}

function StudentApplicationDetailPage() {
  return (
    <ProtectedRoute allowedRoles={["student"]}>
      <StudentApplicationDetailContent />
    </ProtectedRoute>
  );
}
