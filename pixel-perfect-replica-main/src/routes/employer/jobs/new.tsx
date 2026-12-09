import { Link, createFileRoute, useNavigate } from "@tanstack/react-router";
import { useQueryClient } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react";
import { useState } from "react";
import { EmployerJobForm } from "@/components/careerbridge/employer-job-form";
import { EmployerNav } from "@/components/careerbridge/employer-nav";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";
import { apiErrorMessage, apiFieldErrors } from "@/services/api-client";
import { employerApi } from "@/services/employer-api";
import type { EmployerJobPayload, EmployerProfile } from "@/types/careerbridge";

export const Route = createFileRoute("/employer/jobs/new")({
  head: () => ({
    meta: [{ title: "Post a Job | CareerBridge" }],
  }),
  component: EmployerNewJobPage,
});

function EmployerNewJobContent() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const profile = user?.profile as EmployerProfile | null | undefined;

  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

  const handleCreate = async (payload: EmployerJobPayload) => {
    setSubmitting(true);
    setErrorMessage(null);
    setFieldErrors({});
    try {
      await employerApi.createJob(payload);
      await queryClient.invalidateQueries({ queryKey: ["employer-jobs"] });
      await queryClient.invalidateQueries({ queryKey: ["employer-dashboard"] });
      await navigate({ to: "/employer/jobs" });
    } catch (err) {
      setErrorMessage(apiErrorMessage(err));
      setFieldErrors(apiFieldErrors(err));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="min-h-screen bg-background text-foreground">
      <EmployerNav active="new-job" />

      <main className="page-width content-section space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <span className="section-eyebrow">NEW VACANCY</span>
            <h1 className="text-2xl font-bold tracking-tight mt-1">Post a New Job</h1>
            <p className="text-sm text-muted-foreground mt-1">
              New postings start as <strong>Pending</strong> until an administrator reviews and
              approves them.
            </p>
          </div>
          <Button asChild variant="ghost" size="sm">
            <Link to="/employer/jobs">
              <ArrowLeft size={15} /> Back to My Jobs
            </Link>
          </Button>
        </div>

        <EmployerJobForm
          defaultCompanyName={profile?.company_name}
          submitLabel="Submit for Approval"
          submitting={submitting}
          errorMessage={errorMessage}
          fieldErrors={fieldErrors}
          onSubmit={handleCreate}
        />
      </main>
    </div>
  );
}

function EmployerNewJobPage() {
  return (
    <ProtectedRoute allowedRoles={["employer"]}>
      <EmployerNewJobContent />
    </ProtectedRoute>
  );
}
