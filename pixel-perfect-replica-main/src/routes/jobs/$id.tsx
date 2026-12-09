import { Link, createFileRoute } from "@tanstack/react-router";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import {
  AlertCircle,
  ArrowLeft,
  Bookmark,
  BriefcaseBusiness,
  Building2,
  CheckCircle2,
  Clock,
  ExternalLink,
  Loader2,
  MapPin,
  ShieldCheck,
  WifiOff,
} from "lucide-react";
import { useEffect, useState, type FormEvent } from "react";
import { Brand } from "@/components/careerbridge/brand";
import { ThemeToggle } from "@/components/careerbridge/theme-toggle";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { useAuth } from "@/context/auth-context";
import { formatJobSourceLabel, resolveJobApplicationAction } from "@/lib/job-navigation";
import { apiErrorMessage as apiClientErrorMessage } from "@/services/api-client";
import { apiErrorMessage, publicApi } from "@/services/public-api";
import { studentApi } from "@/services/student-api";
import { MatchScoreBreakdown } from "@/components/MatchScoreCard";
import type { Job, StudentApplication } from "@/types/careerbridge";

export const Route = createFileRoute("/jobs/$id")({
  head: () => ({
    meta: [{ title: "Job Details | CareerBridge" }],
  }),
  component: JobDetailsPage,
});

function formatJobSalary(job: Job): string {
  if (job.salary && job.salary.trim() !== "") return job.salary;
  if (job.salary_min != null || job.salary_max != null) {
    const currency = job.currency ? `${job.currency} ` : "";
    if (job.salary_min != null && job.salary_max != null) {
      return `${currency}${job.salary_min.toLocaleString()} – ${job.salary_max.toLocaleString()}`;
    }
    const single = job.salary_min ?? job.salary_max;
    return single != null ? `${currency}${single.toLocaleString()}` : "Salary not provided";
  }
  return "Salary not provided";
}

function JobDetailsPage() {
  const { id } = Route.useParams();
  const { user } = useAuth();
  const queryClient = useQueryClient();

  const [ready, setReady] = useState(false);
  const [applyModalOpen, setApplyModalOpen] = useState(false);
  const [selectedResumeId, setSelectedResumeId] = useState<string>("");
  const [coverLetter, setCoverLetter] = useState("");
  const [applySubmitting, setApplySubmitting] = useState(false);
  const [applyError, setApplyError] = useState<string | null>(null);
  const [applySuccess, setApplySuccess] = useState<string | null>(null);
  const [appliedApp, setAppliedApp] = useState<StudentApplication | null>(null);
  const [saveBusy, setSaveBusy] = useState(false);
  const [saveMessage, setSaveMessage] = useState<string | null>(null);

  useEffect(() => {
    setReady(true);
  }, []);

  const isStudent = user?.role === "student";

  const jobQuery = useQuery({
    queryKey: ["job-details", id],
    queryFn: () => publicApi.jobDetails(id),
    enabled: ready && Boolean(id),
    retry: false,
  });

  const resumesQuery = useQuery({
    queryKey: ["student-resumes"],
    queryFn: studentApi.getResumes,
    enabled: ready && isStudent,
    retry: false,
  });

  const savedJobsQuery = useQuery({
    queryKey: ["student-saved-jobs"],
    queryFn: studentApi.getSavedJobs,
    enabled: ready && isStudent,
    retry: false,
  });

  const resumeScorePreviewQuery = useQuery({
    queryKey: ["job-resume-score-preview", id, selectedResumeId],
    queryFn: () => studentApi.previewResumeScore(selectedResumeId, id),
    enabled: ready && isStudent && applyModalOpen && Boolean(selectedResumeId) && Boolean(id),
    retry: false,
  });

  useEffect(() => {
    const resumes = resumesQuery.data;
    if (resumes && resumes.length > 0 && selectedResumeId === "") {
      const primary = resumes.find((r) => r.is_primary) ?? resumes[0];
      if (primary) {
        setSelectedResumeId(String(primary.id));
      }
    }
  }, [resumesQuery.data, selectedResumeId]);

  const job = jobQuery.data;
  const action = job ? resolveJobApplicationAction(job) : null;
  const sourceLabel = job ? formatJobSourceLabel(job.source) : "";
  const isSaved = Boolean(
    job && (savedJobsQuery.data ?? []).some((item) => String(item.id) === String(job.id)),
  );

  const handleToggleSave = async () => {
    if (!job || !isStudent) return;
    setSaveBusy(true);
    setSaveMessage(null);
    try {
      if (isSaved) {
        await studentApi.unsaveJob(job.id);
        setSaveMessage("Removed from saved jobs.");
      } else {
        await studentApi.saveJob(job.id);
        setSaveMessage("Saved to your wishlist.");
      }
      await queryClient.invalidateQueries({ queryKey: ["student-saved-jobs"] });
      await queryClient.invalidateQueries({ queryKey: ["student-dashboard"] });
    } catch (err) {
      setSaveMessage(apiClientErrorMessage(err));
    } finally {
      setSaveBusy(false);
    }
  };

  const handleApplySubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!job) return;

    setApplyError(null);
    setApplySuccess(null);
    setAppliedApp(null);

    if (!selectedResumeId) {
      setApplyError("Please select or upload a resume before applying.");
      return;
    }

    setApplySubmitting(true);
    try {
      const created = await studentApi.applyToJob(job.id, {
        resume_id: Number(selectedResumeId),
        cover_letter: coverLetter.trim() || undefined,
      });
      setAppliedApp(created);
      setApplySuccess("Your application has been submitted! You can track it in My Applications.");
      await queryClient.invalidateQueries({ queryKey: ["student-applications"] });
      await queryClient.invalidateQueries({ queryKey: ["student-dashboard"] });
    } catch (err) {
      setApplyError(apiClientErrorMessage(err));
    } finally {
      setApplySubmitting(false);
    }
  };

  return (
    <div className="min-h-screen bg-background text-foreground">
      <header className="site-header">
        <div className="page-width header-inner">
          <Link to="/" aria-label="CareerBridge home">
            <Brand />
          </Link>
          <div className="header-actions">
            <ThemeToggle />
            {isStudent && (
              <Button asChild variant="ghost">
                <Link to="/student/dashboard">Dashboard</Link>
              </Button>
            )}
            <Button asChild variant="ghost">
              <Link to="/jobs">
                <ArrowLeft /> Back to Jobs
              </Link>
            </Button>
          </div>
        </div>
      </header>

      <main className="page-width content-section">
        {!ready || jobQuery.isFetching ? (
          <div className="job-card max-w-4xl mx-auto p-8" aria-label="Loading job details">
            <div className="h-6 w-32 bg-muted rounded mb-4" />
            <div className="h-8 w-2/3 bg-muted rounded mb-3" />
            <div className="h-4 w-1/3 bg-muted rounded mb-6" />
            <div className="h-24 w-full bg-muted rounded" />
          </div>
        ) : jobQuery.isError || !job || !action ? (
          <div className="jobs-state max-w-2xl mx-auto" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h1>Unable to load this vacancy</h1>
            <p>{apiErrorMessage(jobQuery.error)}</p>
            <div className="flex flex-wrap justify-center gap-3 mt-4">
              <Button variant="outline" onClick={() => void jobQuery.refetch()}>
                Try Again
              </Button>
              <Button asChild>
                <Link to="/jobs">Browse Jobs</Link>
              </Button>
            </div>
          </div>
        ) : (
          <article className="job-card max-w-4xl mx-auto p-6 md:p-8 space-y-6">
            <div className="flex flex-wrap items-start justify-between gap-4 border-b border-border pb-6">
              <div className="space-y-2">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="source-badge">{sourceLabel}</span>
                  {job.category && (
                    <span className="text-xs px-2.5 py-1 rounded bg-secondary text-secondary-foreground">
                      {job.category}
                    </span>
                  )}
                </div>
                <h1 className="text-2xl md:text-3xl font-bold tracking-tight">{job.title}</h1>
                <div className="flex flex-wrap items-center gap-4 text-sm text-muted-foreground pt-1">
                  <span className="inline-flex items-center gap-1.5">
                    <Building2 size={15} />
                    {job.company_name || job.company}
                  </span>
                  <span className="inline-flex items-center gap-1.5">
                    <MapPin size={15} />
                    {job.location || "Location not specified"}
                  </span>
                  <span className="inline-flex items-center gap-1.5">
                    <BriefcaseBusiness size={15} />
                    {job.job_type || "Not specified"}
                  </span>
                </div>
              </div>

              <div className="flex flex-col items-start sm:items-end gap-2">
                <div className="text-sm font-semibold text-foreground">{formatJobSalary(job)}</div>
                <div className="flex flex-wrap items-center gap-2">
                  {isStudent && (
                    <Button
                      variant="outline"
                      size="lg"
                      disabled={saveBusy}
                      onClick={() => void handleToggleSave()}
                    >
                      <Bookmark size={16} /> {isSaved ? "Saved" : "Save Job"}
                    </Button>
                  )}

                  {action.kind === "external" ? (
                    <Button asChild size="lg">
                      <a href={action.url} target={action.target} rel={action.rel}>
                        {action.label} <ExternalLink size={16} />
                      </a>
                    </Button>
                  ) : action.kind === "internal" ? (
                    <Button
                      size="lg"
                      onClick={() => {
                        setApplyError(null);
                        setApplySuccess(null);
                        setApplyModalOpen(true);
                      }}
                    >
                      {action.label}
                    </Button>
                  ) : (
                    <Button size="lg" disabled>
                      Application Link Unavailable
                    </Button>
                  )}
                </div>
                {saveMessage && <p className="text-xs text-muted-foreground">{saveMessage}</p>}
              </div>
            </div>

            {action.kind === "external" ? (
              <div className="flex items-start gap-2.5 rounded-md border border-border bg-accent/50 p-3.5 text-sm">
                <ShieldCheck size={18} className="text-primary shrink-0 mt-0.5" />
                <div>
                  <strong>External Vacancy ({action.providerLabel}):</strong> Clicking{" "}
                  <strong>Apply Now</strong> opens the original {action.providerLabel} application
                  page safely in a new tab.
                </div>
              </div>
            ) : action.kind === "unavailable" ? (
              <div className="flex items-start gap-2.5 rounded-md border border-destructive/30 bg-destructive/5 p-3.5 text-sm text-destructive">
                <AlertCircle size={18} className="shrink-0 mt-0.5" />
                <div>{action.reason}</div>
              </div>
            ) : (
              <div className="flex items-start gap-2.5 rounded-md border border-border bg-accent/50 p-3.5 text-sm">
                <ShieldCheck size={18} className="text-primary shrink-0 mt-0.5" />
                <div>
                  <strong>Employer-Posted on CareerBridge:</strong> Applications for this vacancy are
                  submitted and tracked directly inside CareerBridge.
                </div>
              </div>
            )}

            <section className="space-y-3">
              <h2 className="text-lg font-semibold">Job Description</h2>
              <p className="text-sm leading-relaxed text-muted-foreground whitespace-pre-line">
                {job.description || "Detailed job description was not provided by the source."}
              </p>
            </section>

            {job.skills && job.skills.length > 0 && (
              <section className="space-y-2">
                <h2 className="text-base font-semibold">Skills</h2>
                <div className="flex flex-wrap gap-2">
                  {job.skills.map((skill) => (
                    <span
                      key={skill}
                      className="text-xs px-2.5 py-1 rounded-md border border-border bg-background"
                    >
                      {skill}
                    </span>
                  ))}
                </div>
              </section>
            )}

            {job.requirements && job.requirements.length > 0 && (
              <section className="space-y-2">
                <h2 className="text-base font-semibold">Requirements</h2>
                <ul className="list-disc pl-5 text-sm text-muted-foreground space-y-1">
                  {job.requirements.map((item) => (
                    <li key={item}>{item}</li>
                  ))}
                </ul>
              </section>
            )}

            {job.benefits && job.benefits.length > 0 && (
              <section className="space-y-2">
                <h2 className="text-base font-semibold">Benefits</h2>
                <ul className="list-disc pl-5 text-sm text-muted-foreground space-y-1">
                  {job.benefits.map((item) => (
                    <li key={item}>{item}</li>
                  ))}
                </ul>
              </section>
            )}

            <div className="flex flex-wrap items-center justify-between gap-2 pt-4 border-t border-border text-xs text-muted-foreground">
              <span>Source: {sourceLabel}</span>
              {job.last_checked_at && (
                <span className="inline-flex items-center gap-1">
                  <Clock size={13} /> Last checked: {job.last_checked_at}
                </span>
              )}
            </div>
          </article>
        )}
      </main>

      <Dialog open={applyModalOpen} onOpenChange={setApplyModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Apply inside CareerBridge</DialogTitle>
            <DialogDescription>
              {job ? `Submit your application for ${job.title} at ${job.company_name || job.company}.` : ""}
            </DialogDescription>
          </DialogHeader>

          {!user ? (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">
                Please sign in with a Job Seeker account to apply for this vacancy.
              </p>
              <div className="flex flex-wrap justify-end gap-2">
                <Button asChild variant="outline">
                  <Link to="/register/student">Create Student Account</Link>
                </Button>
                <Button asChild>
                  <Link to="/login">Sign In</Link>
                </Button>
              </div>
            </div>
          ) : !isStudent ? (
            <p className="text-sm text-muted-foreground">
              Only Job Seeker accounts can submit applications. You are currently signed in as{" "}
              <strong>{user.role}</strong>.
            </p>
          ) : applySuccess ? (
            <div className="space-y-4">
              <div className="flex items-start gap-2 rounded-md border border-primary/30 bg-accent p-3 text-sm">
                <CheckCircle2 size={18} className="text-primary shrink-0 mt-0.5" />
                <span>{applySuccess}</span>
              </div>
              {appliedApp && (
                <MatchScoreBreakdown
                  score={appliedApp.match_score}
                  details={appliedApp.match_details}
                />
              )}
              <div className="flex justify-end gap-2">
                <Button variant="outline" onClick={() => setApplyModalOpen(false)}>
                  Close
                </Button>
                <Button asChild>
                  <Link to="/student/applications">View My Applications</Link>
                </Button>
              </div>
            </div>
          ) : (resumesQuery.data ?? []).length === 0 ? (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">
                You need at least one uploaded resume (PDF or DOCX) before applying.
              </p>
              <div className="flex justify-end gap-2">
                <Button variant="outline" onClick={() => setApplyModalOpen(false)}>
                  Cancel
                </Button>
                <Button asChild>
                  <Link to="/student/resumes">Upload Resume</Link>
                </Button>
              </div>
            </div>
          ) : (
            <form onSubmit={(e) => void handleApplySubmit(e)} className="space-y-4">
              {applyError && (
                <div
                  role="alert"
                  className="rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                >
                  {applyError}
                </div>
              )}

              <div className="space-y-1.5">
                <label htmlFor="apply-resume" className="text-sm font-medium block">
                  Select Resume *
                </label>
                <select
                  id="apply-resume"
                  required
                  value={selectedResumeId}
                  onChange={(e) => setSelectedResumeId(e.target.value)}
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                >
                  {(resumesQuery.data ?? []).map((res) => (
                    <option key={res.id} value={String(res.id)}>
                      {res.original_filename} {res.is_primary ? "(Primary)" : ""}
                    </option>
                  ))}
                </select>
              </div>

              {resumeScorePreviewQuery.data && (
                <MatchScoreBreakdown
                  score={resumeScorePreviewQuery.data.match_score}
                  details={resumeScorePreviewQuery.data.match_details}
                  compact
                />
              )}

              <div className="space-y-1.5">
                <label htmlFor="apply-cover" className="text-sm font-medium block">
                  Cover Letter (Optional)
                </label>
                <textarea
                  id="apply-cover"
                  rows={4}
                  maxLength={4000}
                  value={coverLetter}
                  onChange={(e) => setCoverLetter(e.target.value)}
                  placeholder="Briefly explain why you're a strong fit for this role…"
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
              </div>

              <div className="flex justify-end gap-2">
                <Button
                  type="button"
                  variant="outline"
                  onClick={() => setApplyModalOpen(false)}
                >
                  Cancel
                </Button>
                <Button type="submit" disabled={applySubmitting}>
                  {applySubmitting ? (
                    <>
                      <Loader2 size={15} className="animate-spin" /> Submitting…
                    </>
                  ) : (
                    "Submit Application"
                  )}
                </Button>
              </div>
            </form>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
