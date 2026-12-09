import { createFileRoute } from "@tanstack/react-router";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Download, FileText, Loader2, Sparkles, Trash2, Upload, WifiOff } from "lucide-react";
import { useEffect, useRef, useState, type ChangeEvent, type FormEvent } from "react";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { StudentNav } from "@/components/careerbridge/student-nav";
import { MatchScoreBadge, MatchScoreBreakdown } from "@/components/MatchScoreCard";
import { Button } from "@/components/ui/button";
import { apiErrorMessage } from "@/services/api-client";
import { publicApi } from "@/services/public-api";
import {
  studentApi,
  studentEndpoints,
  validateResumeClientFile,
} from "@/services/student-api";

export const Route = createFileRoute("/student/resumes")({
  head: () => ({
    meta: [{ title: "Resume Management | CareerBridge" }],
  }),
  component: StudentResumesPage,
});

function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function StudentResumesContent() {
  const queryClient = useQueryClient();
  const [ready, setReady] = useState(false);
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);
  const [dragOver, setDragOver] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [uploadError, setUploadError] = useState<string | null>(null);
  const [uploadSuccess, setUploadSuccess] = useState<string | null>(null);
  const [scoringResumeId, setScoringResumeId] = useState<number | null>(null);
  const [selectedJobId, setSelectedJobId] = useState<string>("");

  useEffect(() => {
    setReady(true);
  }, []);

  const resumesQuery = useQuery({
    queryKey: ["student-resumes"],
    queryFn: studentApi.getResumes,
    enabled: ready,
    retry: false,
  });

  const jobsListQuery = useQuery({
    queryKey: ["resume-score-jobs"],
    queryFn: () => publicApi.search({ per_page: 25 }),
    enabled: ready,
    retry: false,
  });

  useEffect(() => {
    const resumes = resumesQuery.data;
    if (resumes && resumes.length > 0 && scoringResumeId === null) {
      const primary = resumes.find((r) => r.is_primary) ?? resumes[0];
      if (primary) {
        setScoringResumeId(primary.id);
      }
    }
  }, [resumesQuery.data, scoringResumeId]);

  const scorePreviewQuery = useQuery({
    queryKey: ["student-resume-score", scoringResumeId, selectedJobId],
    queryFn: () =>
      studentApi.previewResumeScore(
        scoringResumeId as number,
        selectedJobId ? Number(selectedJobId) : undefined,
      ),
    enabled: ready && scoringResumeId !== null,
    retry: false,
  });

  const applySelectedFile = (file: File | null) => {
    setUploadError(null);
    setUploadSuccess(null);
    if (file) {
      const validationError = validateResumeClientFile(file);
      if (validationError) {
        setUploadError(validationError);
        setSelectedFile(null);
        return;
      }
    }
    setSelectedFile(file);
  };

  const handleFileChange = (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0] ?? null;
    applySelectedFile(file);
  };

  const handleUpload = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setUploadError(null);
    setUploadSuccess(null);

    const validationError = validateResumeClientFile(selectedFile);
    if (validationError || !selectedFile) {
      setUploadError(validationError || "Please select a valid PDF or DOCX resume.");
      return;
    }

    setUploading(true);
    try {
      const uploaded = await studentApi.uploadResume(selectedFile, true);
      setSelectedFile(null);
      if (fileInputRef.current) {
        fileInputRef.current.value = "";
      }
      setScoringResumeId(uploaded.id);
      setUploadSuccess("Resume uploaded securely and scored below.");
      await queryClient.invalidateQueries({ queryKey: ["student-resumes"] });
      await queryClient.invalidateQueries({ queryKey: ["student-dashboard"] });
      await queryClient.invalidateQueries({ queryKey: ["student-resume-score"] });
    } catch (err) {
      setUploadError(apiErrorMessage(err));
    } finally {
      setUploading(false);
    }
  };

  const handleDelete = async (id: number) => {
    setUploadError(null);
    setUploadSuccess(null);
    try {
      await studentApi.deleteResume(id);
      await queryClient.invalidateQueries({ queryKey: ["student-resumes"] });
      await queryClient.invalidateQueries({ queryKey: ["student-dashboard"] });
    } catch (err) {
      setUploadError(apiErrorMessage(err));
    }
  };

  return (
    <div className="min-h-screen bg-background text-foreground">
      <StudentNav active="resumes" />

      <main className="page-width content-section space-y-6">
        <div>
          <span className="section-eyebrow">PRIVATE RESUME VAULT</span>
          <h1 className="text-2xl font-bold tracking-tight mt-1">Manage Your Resumes</h1>
          <p className="text-sm text-muted-foreground mt-1">
            Upload PDF or DOCX resumes (max 20 MB). Files are stored privately outside public web
            directories.
          </p>
        </div>

        <form onSubmit={(e) => void handleUpload(e)} className="job-card p-6 space-y-4">
          {uploadError && (
            <div
              role="alert"
              className="rounded-md border border-destructive/30 bg-destructive/5 px-3.5 py-2.5 text-sm text-destructive"
            >
              {uploadError}
            </div>
          )}
          {uploadSuccess && (
            <div
              role="status"
              className="rounded-md border border-primary/30 bg-accent px-3.5 py-2.5 text-sm"
            >
              {uploadSuccess}
            </div>
          )}

          <div
            onDragOver={(e) => {
              e.preventDefault();
              setDragOver(true);
            }}
            onDragLeave={() => setDragOver(false)}
            onDrop={(e) => {
              e.preventDefault();
              setDragOver(false);
              const dropped = e.dataTransfer.files?.[0] ?? null;
              applySelectedFile(dropped);
            }}
            className={`rounded-lg border-2 border-dashed p-5 transition-colors flex flex-col sm:flex-row sm:items-center justify-between gap-4 ${
              dragOver
                ? "border-primary bg-primary/5"
                : "border-border bg-secondary/20"
            }`}
          >
            <input
              ref={fileInputRef}
              type="file"
              accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
              onChange={handleFileChange}
              aria-label="Choose resume file"
              className="sr-only"
            />
            <div className="space-y-1">
              <div className="text-sm font-medium text-foreground">
                {selectedFile
                  ? `Selected: ${selectedFile.name} (${formatBytes(selectedFile.size)})`
                  : "Select or drag & drop your PDF or DOCX resume here"}
              </div>
              <p className="text-xs text-muted-foreground">
                Supported formats: .pdf, .docx · Max size: 20 MB
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-2.5 shrink-0">
              <Button
                type="button"
                variant="outline"
                disabled={uploading}
                onClick={() => fileInputRef.current?.click()}
              >
                <FileText size={16} />
                {selectedFile ? "Change File" : "Choose File"}
              </Button>
              <Button type="submit" disabled={uploading || !selectedFile}>
                {uploading ? (
                  <>
                    <Loader2 size={16} className="animate-spin" /> Uploading…
                  </>
                ) : (
                  <>
                    <Upload size={16} /> Upload Resume
                  </>
                )}
              </Button>
            </div>
          </div>
        </form>

        {!ready || resumesQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading resumes…
          </div>
        ) : resumesQuery.isError ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load resumes</h2>
            <p>{apiErrorMessage(resumesQuery.error)}</p>
            <Button variant="outline" onClick={() => void resumesQuery.refetch()}>
              Try Again
            </Button>
          </div>
        ) : (resumesQuery.data ?? []).length === 0 ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <FileText size={26} />
            </span>
            <h2>No resumes uploaded yet</h2>
            <p>Upload a PDF or DOCX resume above to attach to employer-posted job applications.</p>
          </div>
        ) : (
          <div className="space-y-3">
            {(resumesQuery.data ?? []).map((resume) => (
              <div
                key={resume.id}
                className="job-card p-4 flex flex-wrap items-center justify-between gap-4"
              >
                <div className="flex items-center gap-3">
                  <span className="company-mark">
                    <FileText size={20} />
                  </span>
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="font-semibold text-sm">{resume.original_filename}</span>
                      {resume.is_primary && <span className="source-badge">Primary</span>}
                    </div>
                    <p className="text-xs text-muted-foreground">
                      {formatBytes(resume.file_size)} · Uploaded {resume.created_at}
                    </p>
                  </div>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  <Button
                    type="button"
                    variant={scoringResumeId === resume.id ? "default" : "secondary"}
                    size="sm"
                    onClick={() => setScoringResumeId(resume.id)}
                  >
                    <Sparkles size={14} /> Check Score
                  </Button>
                  <Button asChild variant="outline" size="sm">
                    <a
                      href={studentEndpoints.downloadResume(resume.id)}
                      target="_blank"
                      rel="noopener noreferrer"
                    >
                      <Download size={14} /> Download
                    </a>
                  </Button>
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => void handleDelete(resume.id)}
                    aria-label={`Delete ${resume.original_filename}`}
                  >
                    <Trash2 size={14} /> Delete
                  </Button>
                </div>
              </div>
            ))}
          </div>
        )}

        {(resumesQuery.data ?? []).length > 0 && scoringResumeId !== null && (
          <section className="job-card p-6 space-y-4" aria-labelledby="resume-score-heading">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
              <div>
                <span className="section-eyebrow">RESUME MATCH ANALYZER</span>
                <h2 id="resume-score-heading" className="text-lg font-bold flex items-center gap-2 mt-0.5">
                  <Sparkles size={18} className="text-primary" />
                  Resume Score Checker
                </h2>
                <p className="text-xs text-muted-foreground mt-0.5">
                  Check how well your uploaded resume matches any job before applying.
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <select
                  aria-label="Select a job to check resume match score"
                  value={selectedJobId}
                  onChange={(e) => setSelectedJobId(e.target.value)}
                  className="border border-border rounded-md px-3 py-2 text-xs bg-background max-w-xs"
                >
                  <option value="">Top Recommended Jobs (Auto)</option>
                  {(jobsListQuery.data?.items ?? []).map((j) => (
                    <option key={j.id} value={String(j.id)}>
                      {j.title} — {j.company_name || j.company}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            {scorePreviewQuery.isFetching ? (
              <div className="py-6 flex items-center justify-center gap-2 text-sm text-muted-foreground">
                <Loader2 size={16} className="animate-spin" /> Analyzing resume content &amp; skills…
              </div>
            ) : scorePreviewQuery.isError ? (
              <div className="text-sm text-destructive">
                {apiErrorMessage(scorePreviewQuery.error)}
              </div>
            ) : scorePreviewQuery.data ? (
              <div className="space-y-4">
                <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                  <span>
                    File: <strong className="text-foreground">{scorePreviewQuery.data.resume_filename}</strong>
                  </span>
                  <span>·</span>
                  <span>
                    Extracted words: <strong className="text-foreground">{scorePreviewQuery.data.word_count}</strong>
                  </span>
                  <span>·</span>
                  <span>
                    {scorePreviewQuery.data.resume_text_extracted
                      ? "Resume text parsed cleanly"
                      : "Limited text extracted (image/scanned PDF — profile skills still scored)"}
                  </span>
                </div>

                {scorePreviewQuery.data.match_details && scorePreviewQuery.data.match_score !== undefined ? (
                  <div className="space-y-2">
                    <div className="text-sm font-semibold">
                      Match for: {scorePreviewQuery.data.job_title} ({scorePreviewQuery.data.company_name})
                    </div>
                    <MatchScoreBreakdown
                      score={scorePreviewQuery.data.match_score}
                      details={scorePreviewQuery.data.match_details}
                    />
                  </div>
                ) : (
                  <div className="space-y-3">
                    {(scorePreviewQuery.data.top_job_matches ?? []).map((m) => (
                      <div key={m.job_id} className="rounded-lg border border-border p-4 space-y-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                          <div>
                            <div className="text-sm font-semibold">{m.job_title}</div>
                            <div className="text-xs text-muted-foreground">{m.company_name}</div>
                          </div>
                          <MatchScoreBadge score={m.match_score} />
                        </div>
                        <MatchScoreBreakdown score={m.match_score} details={m.match_details} compact />
                      </div>
                    ))}
                  </div>
                )}
              </div>
            ) : null}
          </section>
        )}
      </main>
    </div>
  );
}

function StudentResumesPage() {
  return (
    <ProtectedRoute allowedRoles={["student"]}>
      <StudentResumesContent />
    </ProtectedRoute>
  );
}
