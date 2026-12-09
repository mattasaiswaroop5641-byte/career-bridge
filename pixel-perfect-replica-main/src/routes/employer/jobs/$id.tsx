import { Link, createFileRoute } from "@tanstack/react-router";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import {
  ArrowLeft,
  Award,
  CheckCircle2,
  Download,
  ExternalLink,
  Loader2,
  Lock,
  Mail,
  MapPin,
  MessageSquare,
  Users,
  WifiOff,
  XCircle,
} from "lucide-react";
import { useEffect, useState } from "react";
import { EmployerJobForm } from "@/components/careerbridge/employer-job-form";
import { EmployerNav } from "@/components/careerbridge/employer-nav";
import { InterviewChatWindow } from "@/components/careerbridge/interview-chat-window";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { MatchScoreBreakdown } from "@/components/MatchScoreCard";
import { Button } from "@/components/ui/button";
import { apiErrorMessage, apiFieldErrors } from "@/services/api-client";
import { employerApi } from "@/services/employer-api";
import type { EmployerApplicantItem, EmployerJobPayload } from "@/types/careerbridge";

export const Route = createFileRoute("/employer/jobs/$id")({
  head: () => ({
    meta: [{ title: "Manage Job Listing | CareerBridge" }],
  }),
  component: EmployerEditJobPage,
});

function EmployerEditJobContent() {
  const { id } = Route.useParams();
  const queryClient = useQueryClient();
  const [ready, setReady] = useState(false);

  const [submitting, setSubmitting] = useState(false);
  const [saveMessage, setSaveMessage] = useState<string | null>(null);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

  useEffect(() => {
    setReady(true);
  }, []);

  const jobQuery = useQuery({
    queryKey: ["employer-job", id],
    queryFn: () => employerApi.getJob(id),
    enabled: ready && Boolean(id),
    retry: false,
  });

  const applicantsQuery = useQuery({
    queryKey: ["employer-job-applicants", id],
    queryFn: () => employerApi.listJobApplicants(id),
    enabled: ready && Boolean(id),
    retry: false,
  });

  const [statusBusyId, setStatusBusyId] = useState<number | null>(null);
  const [notesByAppId, setNotesByAppId] = useState<Record<number, string>>({});
  const [applicantMessage, setApplicantMessage] = useState<string | null>(null);
  const [activeChatAppId, setActiveChatAppId] = useState<number | null>(null);

  const handleApplicantStatus = async (
    applicant: EmployerApplicantItem,
    nextStatus: "reviewed" | "shortlisted" | "rejected",
  ) => {
    setStatusBusyId(applicant.id);
    setApplicantMessage(null);
    setErrorMessage(null);
    try {
      const notes = notesByAppId[applicant.id] ?? applicant.employer_notes ?? "";
      await employerApi.updateApplicationStatus(applicant.id, {
        status: nextStatus,
        employer_notes: notes.trim() || undefined,
      });
      await queryClient.invalidateQueries({ queryKey: ["employer-job-applicants", id] });
      await queryClient.invalidateQueries({ queryKey: ["employer-job", id] });
      if (nextStatus === "shortlisted") {
        setApplicantMessage(
          `${applicant.candidate_name} has been shortlisted — Online Interview Chat is now open.`,
        );
        setActiveChatAppId(applicant.id);
      } else {
        setApplicantMessage(`${applicant.candidate_name} marked as ${nextStatus}.`);
      }
    } catch (err) {
      setErrorMessage(apiErrorMessage(err));
    } finally {
      setStatusBusyId(null);
    }
  };

  const handleUpdate = async (payload: EmployerJobPayload) => {
    setSubmitting(true);
    setSaveMessage(null);
    setErrorMessage(null);
    setFieldErrors({});
    try {
      await employerApi.updateJob(id, payload);
      await queryClient.invalidateQueries({ queryKey: ["employer-job", id] });
      await queryClient.invalidateQueries({ queryKey: ["employer-jobs"] });
      await queryClient.invalidateQueries({ queryKey: ["employer-dashboard"] });
      setSaveMessage("Job listing updated successfully.");
    } catch (err) {
      setErrorMessage(apiErrorMessage(err));
      setFieldErrors(apiFieldErrors(err));
    } finally {
      setSubmitting(false);
    }
  };

  const handleClose = async () => {
    setSaveMessage(null);
    setErrorMessage(null);
    try {
      await employerApi.closeJob(id);
      await queryClient.invalidateQueries({ queryKey: ["employer-job", id] });
      await queryClient.invalidateQueries({ queryKey: ["employer-jobs"] });
      setSaveMessage("Job listing has been closed.");
    } catch (err) {
      setErrorMessage(apiErrorMessage(err));
    }
  };

  const job = jobQuery.data;

  return (
    <div className="min-h-screen bg-background text-foreground">
      <EmployerNav active="jobs" />

      <main className="page-width content-section space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <Button asChild variant="ghost" size="sm">
            <Link to="/employer/jobs">
              <ArrowLeft size={15} /> Back to My Jobs
            </Link>
          </Button>
          {job && job.availability_status !== "closed" && (
            <Button variant="outline" size="sm" onClick={() => void handleClose()}>
              <Lock size={14} /> Close Listing
            </Button>
          )}
        </div>

        {!ready || jobQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading job listing…
          </div>
        ) : jobQuery.isError || !job ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load job listing</h2>
            <p>{apiErrorMessage(jobQuery.error)}</p>
          </div>
        ) : (
          <>
            <div className="job-card p-5 flex flex-wrap items-center justify-between gap-3">
              <div className="space-y-1">
                <div className="flex items-center gap-2">
                  <span className="source-badge capitalize">
                    Moderation: {job.moderation_status}
                  </span>
                  <span className="text-xs px-2 py-0.5 rounded bg-secondary text-secondary-foreground capitalize">
                    Availability: {job.availability_status}
                  </span>
                </div>
                <h1 className="text-xl font-bold pt-1">{job.title}</h1>
                {job.moderation_status === "rejected" && job.moderation_notes && (
                  <p className="text-sm text-destructive">
                    <strong>Rejection Reason:</strong> {job.moderation_notes} (Editing will resubmit
                    for approval.)
                  </p>
                )}
              </div>
              {job.moderation_status === "approved" && job.availability_status !== "closed" && (
                <Button asChild variant="outline" size="sm">
                  <Link to="/jobs/$id" params={{ id: String(job.id) }}>
                    View Public Page
                  </Link>
                </Button>
              )}
            </div>

            {saveMessage && (
              <div
                role="status"
                className="rounded-md border border-primary/30 bg-accent px-3.5 py-2.5 text-sm"
              >
                {saveMessage}
              </div>
            )}

            <EmployerJobForm
              initial={job}
              submitLabel="Save Changes"
              submitting={submitting}
              errorMessage={errorMessage}
              fieldErrors={fieldErrors}
              onSubmit={handleUpdate}
            />

            {/* Applicants & Resume Match Score Review */}
            <section className="job-card p-6 space-y-5" aria-labelledby="applicants-heading">
              <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
                <div>
                  <span className="section-eyebrow">HR APPLICANT REVIEW</span>
                  <h2 id="applicants-heading" className="text-lg font-bold flex items-center gap-2 mt-0.5">
                    <Users size={18} className="text-primary" />
                    Applicants &amp; Resume Match Scores ({(applicantsQuery.data ?? []).length})
                  </h2>
                </div>
                <span className="text-xs text-muted-foreground">
                  Sorted by Resume Match Score (highest first)
                </span>
              </div>

              {applicantMessage && (
                <div
                  role="status"
                  className="rounded-md border border-primary/30 bg-accent px-3.5 py-2.5 text-sm"
                >
                  {applicantMessage}
                </div>
              )}

              {applicantsQuery.isFetching ? (
                <div className="py-6 flex items-center justify-center gap-2 text-sm text-muted-foreground">
                  <Loader2 size={16} className="animate-spin" /> Loading applicants…
                </div>
              ) : applicantsQuery.isError ? (
                <div className="text-sm text-destructive py-4">
                  Unable to load applicants: {apiErrorMessage(applicantsQuery.error)}
                </div>
              ) : (applicantsQuery.data ?? []).length === 0 ? (
                <div className="text-sm text-muted-foreground py-4">
                  No candidates have applied to this vacancy yet.
                </div>
              ) : (
                <div className="space-y-4">
                  {(applicantsQuery.data ?? []).map((app) => {
                    const noteValue =
                      notesByAppId[app.id] !== undefined
                        ? notesByAppId[app.id]
                        : (app.employer_notes ?? "");

                    return (
                      <article
                        key={app.id}
                        className="rounded-lg border border-border bg-card p-5 space-y-4"
                      >
                        <div className="flex flex-wrap items-start justify-between gap-4">
                          <div className="space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                              <h3 className="text-base font-bold text-foreground">
                                {app.candidate_name}
                              </h3>
                              <span className="source-badge capitalize">{app.status}</span>
                              <span className="text-xs text-muted-foreground">
                                {app.experience_years} yrs exp
                              </span>
                            </div>
                            {app.headline && (
                              <p className="text-sm text-foreground/90">{app.headline}</p>
                            )}
                            <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                              <span className="inline-flex items-center gap-1">
                                <Mail size={12} /> {app.candidate_email}
                              </span>
                              {app.location && (
                                <span className="inline-flex items-center gap-1">
                                  <MapPin size={12} /> {app.location}
                                </span>
                              )}
                              <span>Applied {app.created_at}</span>
                            </div>
                            {(app.portfolio_url || app.linkedin_url || app.github_url) && (
                              <div className="flex flex-wrap gap-3 pt-1 text-xs">
                                {app.portfolio_url && (
                                  <a
                                    href={app.portfolio_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="text-primary hover:underline inline-flex items-center gap-1"
                                  >
                                    Portfolio <ExternalLink size={11} />
                                  </a>
                                )}
                                {app.linkedin_url && (
                                  <a
                                    href={app.linkedin_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="text-primary hover:underline inline-flex items-center gap-1"
                                  >
                                    LinkedIn <ExternalLink size={11} />
                                  </a>
                                )}
                                {app.github_url && (
                                  <a
                                    href={app.github_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="text-primary hover:underline inline-flex items-center gap-1"
                                  >
                                    GitHub <ExternalLink size={11} />
                                  </a>
                                )}
                              </div>
                            )}
                          </div>

                          {app.resume_id && (
                            <Button asChild variant="outline" size="sm">
                              <a
                                href={employerApi.getApplicantResumeDownloadUrl(app.id)}
                                target="_blank"
                                rel="noopener noreferrer"
                              >
                                <Download size={14} />{" "}
                                {app.resume_filename || "Download Resume"}
                              </a>
                            </Button>
                          )}
                        </div>

                        <MatchScoreBreakdown
                          score={app.match_score}
                          details={app.match_details}
                        />

                        {app.achievements.length > 0 && (
                          <div className="space-y-2">
                            <h4 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground flex items-center gap-1.5">
                              <Award size={14} className="text-primary" /> Candidate Achievements (
                              {app.achievements.length})
                            </h4>
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                              {app.achievements.map((ach, idx) => (
                                <div
                                  key={idx}
                                  className="rounded-md border border-border bg-secondary/20 p-3 text-xs space-y-1"
                                >
                                  <div className="font-semibold text-foreground">{ach.title}</div>
                                  {(ach.issuer || ach.year) && (
                                    <div className="text-muted-foreground">
                                      {[ach.issuer, ach.year].filter(Boolean).join(" · ")}
                                    </div>
                                  )}
                                  {ach.description && (
                                    <p className="text-muted-foreground">{ach.description}</p>
                                  )}
                                  {ach.attachment_stored_name && (
                                    <div className="pt-1">
                                      <a
                                        href={employerApi.getApplicantAchievementFileDownloadUrl(
                                          app.id,
                                          ach.attachment_stored_name,
                                        )}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-1 text-primary hover:underline font-medium"
                                      >
                                        <Download size={12} />
                                        {ach.attachment_filename || "Download Certificate"}
                                      </a>
                                    </div>
                                  )}
                                </div>
                              ))}
                            </div>
                          </div>
                        )}

                        {app.skills.length > 0 && (
                          <div className="flex flex-wrap items-center gap-1.5 text-xs">
                            <span className="font-medium text-muted-foreground mr-1">
                              Profile skills:
                            </span>
                            {app.skills.map((skill) => (
                              <span
                                key={skill}
                                className="rounded bg-secondary px-2 py-0.5 text-secondary-foreground"
                              >
                                {skill}
                              </span>
                            ))}
                          </div>
                        )}

                        {app.cover_letter && (
                          <div className="rounded-md bg-secondary/25 p-3 text-xs space-y-1">
                            <div className="font-semibold text-foreground">Cover Letter</div>
                            <p className="text-muted-foreground whitespace-pre-line">
                              {app.cover_letter}
                            </p>
                          </div>
                        )}

                        <div className="border-t border-border pt-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                          <input
                            value={noteValue}
                            onChange={(e) =>
                              setNotesByAppId((prev) => ({
                                ...prev,
                                [app.id]: e.target.value,
                              }))
                            }
                            placeholder="Internal HR notes (private to your company)..."
                            className="flex-1 border border-border rounded-md px-3 py-1.5 text-xs bg-background"
                          />
                          <div className="flex flex-wrap gap-2">
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              disabled={statusBusyId === app.id}
                              onClick={() => void handleApplicantStatus(app, "reviewed")}
                            >
                              Mark Reviewing
                            </Button>
                            <Button
                              type="button"
                              size="sm"
                              disabled={statusBusyId === app.id}
                              onClick={() => void handleApplicantStatus(app, "shortlisted")}
                            >
                              <CheckCircle2 size={14} /> Shortlist
                            </Button>
                            {app.status === "shortlisted" && (
                              <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                onClick={() => setActiveChatAppId(app.id)}
                              >
                                <MessageSquare size={14} /> Interview Chat
                              </Button>
                            )}
                            <Button
                              type="button"
                              variant="destructive"
                              size="sm"
                              disabled={statusBusyId === app.id}
                              onClick={() => void handleApplicantStatus(app, "rejected")}
                            >
                              <XCircle size={14} /> Reject
                            </Button>
                          </div>
                        </div>
                      </article>
                    );
                  })}
                </div>
              )}
            </section>
          </>
        )}
      </main>

      {activeChatAppId !== null && (
        <InterviewChatWindow
          applicationId={activeChatAppId}
          role="employer"
          open={activeChatAppId !== null}
          onClose={() => setActiveChatAppId(null)}
        />
      )}
    </div>
  );
}

function EmployerEditJobPage() {
  return (
    <ProtectedRoute allowedRoles={["employer"]}>
      <EmployerEditJobContent />
    </ProtectedRoute>
  );
}
