import { createFileRoute } from "@tanstack/react-router";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import {
  CheckCircle2,
  Eye,
  Loader2,
  Search,
  WifiOff,
  XCircle,
} from "lucide-react";
import { useEffect, useState } from "react";
import { AdminNav } from "@/components/careerbridge/admin-nav";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { apiErrorMessage } from "@/services/api-client";
import { adminApi } from "@/services/admin-api";
import type { AdminJobItem } from "@/types/careerbridge";

export const Route = createFileRoute("/admin/jobs/")({
  head: () => ({
    meta: [{ title: "Job Moderation | CareerBridge Admin" }],
  }),
  component: AdminModerationJobsPage,
});

function AdminModerationJobsContent() {
  const queryClient = useQueryClient();
  const [ready, setReady] = useState(false);
  const [statusFilter, setStatusFilter] = useState<string>("pending");
  const [keyword, setKeyword] = useState("");
  const [selectedJob, setSelectedJob] = useState<AdminJobItem | null>(null);
  const [notes, setNotes] = useState("");
  const [actionBusy, setActionBusy] = useState(false);
  const [actionError, setActionError] = useState<string | null>(null);
  const [actionMessage, setActionMessage] = useState<string | null>(null);

  useEffect(() => {
    setReady(true);
  }, []);

  const jobsQuery = useQuery({
    queryKey: ["admin-jobs", statusFilter, keyword],
    queryFn: () =>
      adminApi.listJobs({
        moderation_status: statusFilter || undefined,
        keyword: keyword.trim() || undefined,
      }),
    enabled: ready,
    retry: false,
  });

  const openReview = (job: AdminJobItem) => {
    setSelectedJob(job);
    setNotes(job.moderation_notes ?? "");
    setActionError(null);
  };

  const handleModerate = async (action: "approve" | "reject") => {
    if (!selectedJob) return;
    setActionError(null);
    setActionMessage(null);

    if (action === "reject" && notes.trim() === "") {
      setActionError("Please enter moderation notes explaining why the listing is rejected.");
      return;
    }

    setActionBusy(true);
    try {
      await adminApi.moderateJob(selectedJob.id, {
        action,
        moderation_notes: notes.trim() || undefined,
      });
      setSelectedJob(null);
      setActionMessage(
        action === "approve"
          ? "Job approved and published to the public board."
          : "Job rejected and hidden from public listings.",
      );
      await queryClient.invalidateQueries({ queryKey: ["admin-jobs"] });
      await queryClient.invalidateQueries({ queryKey: ["admin-dashboard"] });
    } catch (err) {
      setActionError(apiErrorMessage(err));
    } finally {
      setActionBusy(false);
    }
  };

  const items = jobsQuery.data?.items ?? [];

  return (
    <div className="min-h-screen bg-background text-foreground">
      <AdminNav active="jobs" />

      <main className="page-width content-section space-y-6">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div>
            <span className="section-eyebrow">MODERATION QUEUE</span>
            <h1 className="text-2xl font-bold tracking-tight mt-1">Review Job Listings</h1>
          </div>

          <div className="flex flex-wrap items-center gap-3">
            <label className="flex items-center gap-2 border border-border rounded-md px-3 py-1.5 bg-background">
              <Search size={15} className="text-muted-foreground" />
              <input
                value={keyword}
                onChange={(e) => setKeyword(e.target.value)}
                placeholder="Search title or company"
                className="text-sm bg-transparent outline-none"
              />
            </label>

            <select
              aria-label="Filter moderation status"
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="border border-border rounded-md px-3 py-2 text-sm bg-background"
            >
              <option value="pending">Pending</option>
              <option value="approved">Approved</option>
              <option value="rejected">Rejected</option>
              <option value="">All Statuses</option>
            </select>
          </div>
        </div>

        {actionMessage && (
          <div
            role="status"
            className="rounded-md border border-primary/30 bg-accent px-3.5 py-2.5 text-sm"
          >
            {actionMessage}
          </div>
        )}

        {!ready || jobsQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading moderation queue…
          </div>
        ) : jobsQuery.isError ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load moderation queue</h2>
            <p>{apiErrorMessage(jobsQuery.error)}</p>
          </div>
        ) : items.length === 0 ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <CheckCircle2 size={26} />
            </span>
            <h2>No jobs in this filter</h2>
            <p>Try switching between Pending, Approved, Rejected, or All Statuses.</p>
          </div>
        ) : (
          <div className="space-y-3">
            {items.map((job) => (
              <article
                key={job.id}
                className="job-card p-5 flex flex-wrap items-start justify-between gap-4"
              >
                <div className="space-y-1.5 max-w-2xl">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="source-badge capitalize">{job.moderation_status}</span>
                    <span className="text-xs px-2 py-0.5 rounded bg-secondary text-secondary-foreground capitalize">
                      {job.source}
                    </span>
                    <span className="text-xs text-muted-foreground">
                      Availability: {job.availability_status}
                    </span>
                  </div>
                  <h2 className="text-lg font-semibold">{job.title}</h2>
                  <p className="text-xs text-muted-foreground">
                    {job.company_name} · {job.location} · {job.job_type}
                    {job.employer_email ? ` · ${job.employer_email}` : ""}
                  </p>
                  {job.moderation_notes && (
                    <p className="text-xs text-muted-foreground">
                      <strong>Notes:</strong> {job.moderation_notes}
                    </p>
                  )}
                </div>

                <Button variant="outline" size="sm" onClick={() => openReview(job)}>
                  <Eye size={14} /> Review &amp; Moderate
                </Button>
              </article>
            ))}
          </div>
        )}
      </main>

      <Dialog
        open={selectedJob !== null}
        onOpenChange={(open) => {
          if (!open) setSelectedJob(null);
        }}
      >
        <DialogContent className="max-w-2xl max-h-[85vh] overflow-y-auto">
          {selectedJob && (
            <>
              <DialogHeader>
                <DialogTitle>{selectedJob.title}</DialogTitle>
                <DialogDescription>
                  {selectedJob.company_name} · {selectedJob.location} ·{" "}
                  <span className="capitalize">{selectedJob.moderation_status}</span>
                </DialogDescription>
              </DialogHeader>

              <div className="space-y-4 text-sm">
                {actionError && (
                  <div
                    role="alert"
                    className="rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2 text-destructive"
                  >
                    {actionError}
                  </div>
                )}

                <div>
                  <h3 className="font-semibold mb-1">Description</h3>
                  <p className="text-muted-foreground whitespace-pre-line">
                    {selectedJob.description}
                  </p>
                </div>

                {selectedJob.skills.length > 0 && (
                  <div>
                    <h3 className="font-semibold mb-1">Skills</h3>
                    <p className="text-muted-foreground">{selectedJob.skills.join(", ")}</p>
                  </div>
                )}

                <div className="space-y-1.5">
                  <label htmlFor="mod-notes" className="font-semibold block">
                    Moderation Notes (required when rejecting)
                  </label>
                  <textarea
                    id="mod-notes"
                    rows={3}
                    value={notes}
                    onChange={(e) => setNotes(e.target.value)}
                    placeholder="Optional approval note or required reason for rejection…"
                    className="w-full border border-border rounded-md px-3 py-2 bg-background"
                  />
                </div>

                <div className="flex flex-wrap justify-end gap-2 pt-2">
                  <Button
                    variant="outline"
                    disabled={actionBusy}
                    onClick={() => void handleModerate("reject")}
                  >
                    <XCircle size={15} /> Reject Listing
                  </Button>
                  <Button disabled={actionBusy} onClick={() => void handleModerate("approve")}>
                    <CheckCircle2 size={15} /> Approve &amp; Publish
                  </Button>
                </div>
              </div>
            </>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}

function AdminModerationJobsPage() {
  return (
    <ProtectedRoute allowedRoles={["admin"]}>
      <AdminModerationJobsContent />
    </ProtectedRoute>
  );
}
