import { Link, createFileRoute, useNavigate } from "@tanstack/react-router";
import { ArrowRight, Loader2, Lock, Mail, ShieldCheck } from "lucide-react";
import { useEffect, useState, type FormEvent } from "react";
import { Brand } from "@/components/careerbridge/brand";
import { ThemeToggle } from "@/components/careerbridge/theme-toggle";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";
import { apiErrorMessage, apiFieldErrors } from "@/services/api-client";
import { getDashboardPathForRole } from "@/services/auth-api";

export const Route = createFileRoute("/login")({
  head: () => ({
    meta: [{ title: "Sign In | CareerBridge" }],
  }),
  component: LoginPage,
});

function LoginPage() {
  const { user, isLoading, login } = useAuth();
  const navigate = useNavigate();

  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

  useEffect(() => {
    if (!isLoading && user) {
      void navigate({ to: getDashboardPathForRole(user.role), replace: true });
    }
  }, [isLoading, user, navigate]);

  const handleSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setErrorMessage(null);
    setFieldErrors({});

    const trimmedEmail = email.trim();
    if (!trimmedEmail || !password) {
      setErrorMessage("Please enter both your email address and password.");
      return;
    }

    setSubmitting(true);
    try {
      const authenticatedUser = await login({ email: trimmedEmail, password });
      await navigate({ to: getDashboardPathForRole(authenticatedUser.role), replace: true });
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
              <Link to="/register/student">Student Sign Up</Link>
            </Button>
            <Button asChild variant="outline">
              <Link to="/register/employer">Employer Sign Up</Link>
            </Button>
          </div>
        </div>
      </header>

      <main className="flex-1 flex items-center justify-center px-4 py-12">
        <div className="job-card w-full max-w-md p-6 md:p-8 space-y-6">
          <div className="space-y-1 text-center">
            <span className="section-eyebrow">WELCOME BACK</span>
            <h1 className="text-2xl font-bold tracking-tight">Sign in to CareerBridge</h1>
            <p className="text-sm text-muted-foreground">
              Access your Job Seeker, Employer, or Administrator dashboard.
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

          <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4" noValidate>
            <div className="space-y-1.5">
              <label htmlFor="login-email" className="text-sm font-medium block">
                Email address
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <Mail size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="login-email"
                  type="email"
                  autoComplete="email"
                  required
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  placeholder="you@example.com"
                  className="w-full bg-transparent text-sm outline-none"
                />
              </div>
              {fieldErrors["email"]?.[0] && (
                <p className="text-xs text-destructive">{fieldErrors["email"][0]}</p>
              )}
            </div>

            <div className="space-y-1.5">
              <div className="flex items-center justify-between">
                <label htmlFor="login-password" className="text-sm font-medium">
                  Password
                </label>
                <Link to="/forgot-password" className="text-xs text-primary hover:underline">
                  Forgot password?
                </Link>
              </div>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <Lock size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="login-password"
                  type="password"
                  autoComplete="current-password"
                  required
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  placeholder="Enter your password"
                  className="w-full bg-transparent text-sm outline-none"
                />
              </div>
              {fieldErrors["password"]?.[0] && (
                <p className="text-xs text-destructive">{fieldErrors["password"][0]}</p>
              )}
            </div>

            <Button type="submit" className="w-full" disabled={submitting}>
              {submitting ? (
                <>
                  <Loader2 size={16} className="animate-spin" /> Signing in…
                </>
              ) : (
                <>
                  Sign In <ArrowRight size={16} />
                </>
              )}
            </Button>
          </form>

          <div className="border-t border-border pt-4 text-center space-y-2 text-xs text-muted-foreground">
            <p>
              Looking for a job?{" "}
              <Link to="/register/student" className="text-primary font-medium hover:underline">
                Register as Job Seeker
              </Link>
            </p>
            <p>
              Hiring talent?{" "}
              <Link to="/register/employer" className="text-primary font-medium hover:underline">
                Register as Employer
              </Link>
            </p>
            <p className="inline-flex items-center justify-center gap-1 pt-1">
              <ShieldCheck size={13} className="text-primary" /> Secured by HTTP-only PHP session
              cookies
            </p>
          </div>
        </div>
      </main>
    </div>
  );
}
