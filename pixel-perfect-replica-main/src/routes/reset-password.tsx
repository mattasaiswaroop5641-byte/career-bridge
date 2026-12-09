import { Link, createFileRoute, useNavigate } from "@tanstack/react-router";
import { ArrowLeft, KeyRound, Loader2, Lock } from "lucide-react";
import { useState, type FormEvent } from "react";
import { Brand } from "@/components/careerbridge/brand";
import { ThemeToggle } from "@/components/careerbridge/theme-toggle";
import { Button } from "@/components/ui/button";
import { apiErrorMessage, apiFieldErrors } from "@/services/api-client";
import { authApi } from "@/services/auth-api";

export const Route = createFileRoute("/reset-password")({
  head: () => ({
    meta: [{ title: "Set New Password | CareerBridge" }],
  }),
  component: ResetPasswordPage,
});

function ResetPasswordPage() {
  const navigate = useNavigate();
  const [token, setToken] = useState("");
  const [password, setPassword] = useState("");
  const [passwordConfirmation, setPasswordConfirmation] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [successMessage, setSuccessMessage] = useState<string | null>(null);

  const handleSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setErrorMessage(null);
    setFieldErrors({});
    setSuccessMessage(null);

    if (password !== passwordConfirmation) {
      setFieldErrors({ password_confirmation: ["Password confirmation does not match."] });
      setErrorMessage("Passwords do not match.");
      return;
    }

    setSubmitting(true);
    try {
      const msg = await authApi.resetPassword({
        token: token.trim(),
        password,
        password_confirmation: passwordConfirmation,
      });
      setSuccessMessage(msg + " Redirecting to Sign In…");
      setTimeout(() => {
        void navigate({ to: "/login" });
      }, 1200);
    } catch (err) {
      setErrorMessage(apiErrorMessage(err));
      setFieldErrors(apiFieldErrors(err));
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
            <span className="section-eyebrow">NEW PASSWORD</span>
            <h1 className="text-2xl font-bold tracking-tight">Complete Password Reset</h1>
            <p className="text-sm text-muted-foreground">
              Paste your single-use 64-character token and choose a strong new password.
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

          {successMessage && (
            <div
              role="status"
              className="rounded-md border border-primary/30 bg-accent px-3.5 py-2.5 text-sm"
            >
              {successMessage}
            </div>
          )}

          <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4">
            <div className="space-y-1.5">
              <label htmlFor="rp-token" className="text-sm font-medium block">
                Reset Token
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <KeyRound size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="rp-token"
                  type="text"
                  required
                  value={token}
                  onChange={(e) => setToken(e.target.value)}
                  placeholder="64-character reset token"
                  className="w-full bg-transparent text-sm outline-none font-mono"
                />
              </div>
              {fieldErrors["token"]?.[0] && (
                <p className="text-xs text-destructive">{fieldErrors["token"][0]}</p>
              )}
            </div>

            <div className="space-y-1.5">
              <label htmlFor="rp-password" className="text-sm font-medium block">
                New Password
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <Lock size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="rp-password"
                  type="password"
                  required
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  placeholder="Min 8 chars, upper, lower, number, symbol"
                  className="w-full bg-transparent text-sm outline-none"
                />
              </div>
              {fieldErrors["password"]?.[0] && (
                <p className="text-xs text-destructive">{fieldErrors["password"][0]}</p>
              )}
            </div>

            <div className="space-y-1.5">
              <label htmlFor="rp-confirm" className="text-sm font-medium block">
                Confirm New Password
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <Lock size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="rp-confirm"
                  type="password"
                  required
                  value={passwordConfirmation}
                  onChange={(e) => setPasswordConfirmation(e.target.value)}
                  placeholder="Re-enter password"
                  className="w-full bg-transparent text-sm outline-none"
                />
              </div>
              {fieldErrors["password_confirmation"]?.[0] && (
                <p className="text-xs text-destructive">
                  {fieldErrors["password_confirmation"][0]}
                </p>
              )}
            </div>

            <Button type="submit" className="w-full" disabled={submitting}>
              {submitting ? (
                <>
                  <Loader2 size={16} className="animate-spin" /> Resetting password…
                </>
              ) : (
                "Update Password"
              )}
            </Button>
          </form>
        </div>
      </main>
    </div>
  );
}
