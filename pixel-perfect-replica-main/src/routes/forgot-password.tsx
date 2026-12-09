import { Link, createFileRoute } from "@tanstack/react-router";
import { ArrowLeft, Loader2, Mail } from "lucide-react";
import { useState, type FormEvent } from "react";
import { Brand } from "@/components/careerbridge/brand";
import { ThemeToggle } from "@/components/careerbridge/theme-toggle";
import { Button } from "@/components/ui/button";
import { apiErrorMessage } from "@/services/api-client";
import { authApi } from "@/services/auth-api";

export const Route = createFileRoute("/forgot-password")({
  head: () => ({
    meta: [{ title: "Forgot Password | CareerBridge" }],
  }),
  component: ForgotPasswordPage,
});

function ForgotPasswordPage() {
  const [email, setEmail] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [statusMessage, setStatusMessage] = useState<string | null>(null);
  const [smtpConfigured, setSmtpConfigured] = useState<boolean | null>(null);

  const handleSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setErrorMessage(null);
    setStatusMessage(null);
    setSubmitting(true);

    try {
      const res = await authApi.forgotPassword(email.trim());
      setStatusMessage(res.message);
      setSmtpConfigured(res.smtp_configured);
    } catch (err) {
      setErrorMessage(apiErrorMessage(err));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="min-h-screen bg-background text-foreground flex flex-col">
      <header className="site-header">
        <div className="page-width header-inner">
          <Link to="/" aria-label="CareerBridge home">
            <Brand />
          </Link>
          <div className="header-actions">
            <ThemeToggle />
            <Button asChild variant="ghost">
              <Link to="/login">
                <ArrowLeft /> Back to Sign In
              </Link>
            </Button>
          </div>
        </div>
      </header>

      <main className="flex-1 flex items-center justify-center px-4 py-12">
        <div className="job-card w-full max-w-md p-6 md:p-8 space-y-5">
          <div className="space-y-1 text-center">
            <span className="section-eyebrow">ACCOUNT RECOVERY</span>
            <h1 className="text-2xl font-bold tracking-tight">Reset your password</h1>
            <p className="text-sm text-muted-foreground">
              Enter your registered email address to request a single-use reset token.
            </p>
          </div>

          {errorMessage && (
            <div
              role="alert"
              className="rounded-md border border-destructive/30 bg-destructive/5 px-3.5 py-2.5 text-sm text-destructive"
            >
              {errorMessage}
            </div>
          )}

          {statusMessage && (
            <div
              role="status"
              className="rounded-md border border-primary/30 bg-accent px-3.5 py-2.5 text-sm space-y-1"
            >
              <p>{statusMessage}</p>
              {smtpConfigured === false && (
                <p className="text-xs text-muted-foreground">
                  Local development mode (SMTP disabled): retrieve the generated token from{" "}
                  <code>careerbridge-backend/storage/logs/dev_password_resets.log</code> and proceed
                  to{" "}
                  <Link to="/reset-password" className="text-primary underline">
                    Reset Password
                  </Link>
                  .
                </p>
              )}
            </div>
          )}

          <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4">
            <div className="space-y-1.5">
              <label htmlFor="fp-email" className="text-sm font-medium block">
                Email Address
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <Mail size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="fp-email"
                  type="email"
                  required
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  placeholder="you@example.com"
                  className="w-full bg-transparent text-sm outline-none"
                />
              </div>
            </div>

            <Button type="submit" className="w-full" disabled={submitting}>
              {submitting ? (
                <>
                  <Loader2 size={16} className="animate-spin" /> Requesting token…
                </>
              ) : (
                "Request Reset Token"
              )}
            </Button>
          </form>

          <div className="text-center text-xs text-muted-foreground pt-2 border-t border-border">
            Already have a reset token?{" "}
            <Link to="/reset-password" className="text-primary font-medium hover:underline">
              Enter Reset Token
            </Link>
          </div>
        </div>
      </main>
    </div>
  );
}
