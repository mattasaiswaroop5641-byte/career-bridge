import { Link, createFileRoute, useNavigate } from "@tanstack/react-router";
import { ArrowRight, GraduationCap, Loader2, Lock, Mail, MapPin, User } from "lucide-react";
import { useEffect, useState, type FormEvent } from "react";
import { Brand } from "@/components/careerbridge/brand";
import { ThemeToggle } from "@/components/careerbridge/theme-toggle";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";
import { apiErrorMessage, apiFieldErrors } from "@/services/api-client";
import { getDashboardPathForRole } from "@/services/auth-api";

export const Route = createFileRoute("/register/student")({
  head: () => ({
    meta: [{ title: "Student & Job Seeker Registration | CareerBridge" }],
  }),
  component: StudentRegisterPage,
});

function StudentRegisterPage() {
  const { user, isLoading, register } = useAuth();
  const navigate = useNavigate();

  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [headline, setHeadline] = useState("");
  const [location, setLocation] = useState("");
  const [password, setPassword] = useState("");
  const [passwordConfirmation, setPasswordConfirmation] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [successMessage, setSuccessMessage] = useState<string | null>(null);

  useEffect(() => {
    if (!isLoading && user) {
      void navigate({ to: getDashboardPathForRole(user.role), replace: true });
    }
  }, [isLoading, user, navigate]);

  const handleSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setErrorMessage(null);
    setFieldErrors({});
    setSuccessMessage(null);

    if (password !== passwordConfirmation) {
      setFieldErrors({ password_confirmation: ["Password confirmation does not match."] });
      setErrorMessage("Please check your form inputs.");
      return;
    }

    setSubmitting(true);
    try {
      await register({
        name: name.trim(),
        email: email.trim(),
        role: "student",
        password,
        password_confirmation: passwordConfirmation,
        headline: headline.trim() || undefined,
        location: location.trim() || undefined,
      });
      setSuccessMessage("Account created successfully! Redirecting you to Sign In…");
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
              <Link to="/register/employer">Employer Sign Up</Link>
            </Button>
            <Button asChild variant="outline">
              <Link to="/login">Sign In</Link>
            </Button>
          </div>
        </div>
      </header>

      <main className="flex-1 flex items-center justify-center px-4 py-10">
        <div className="job-card w-full max-w-lg p-6 md:p-8 space-y-6">
          <div className="space-y-1 text-center">
            <span className="section-eyebrow">JOB SEEKER ACCOUNT</span>
            <h1 className="text-2xl font-bold tracking-tight">Create your Student Profile</h1>
            <p className="text-sm text-muted-foreground">
              Discover verified jobs, save opportunities, and track applications.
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
              className="rounded-md border border-primary/30 bg-accent px-3.5 py-2.5 text-sm text-foreground"
            >
              {successMessage}
            </div>
          )}

          <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4" noValidate>
            <div className="space-y-1.5">
              <label htmlFor="stu-name" className="text-sm font-medium block">
                Full Name *
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <User size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="stu-name"
                  type="text"
                  required
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="Aarav Sharma"
                  className="w-full bg-transparent text-sm outline-none"
                />
              </div>
              {fieldErrors["name"]?.[0] && (
                <p className="text-xs text-destructive">{fieldErrors["name"][0]}</p>
              )}
            </div>

            <div className="space-y-1.5">
              <label htmlFor="stu-email" className="text-sm font-medium block">
                Email Address *
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <Mail size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="stu-email"
                  type="email"
                  required
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  placeholder="student@example.com"
                  className="w-full bg-transparent text-sm outline-none"
                />
              </div>
              {fieldErrors["email"]?.[0] && (
                <p className="text-xs text-destructive">{fieldErrors["email"][0]}</p>
              )}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <label htmlFor="stu-headline" className="text-sm font-medium block">
                  Headline
                </label>
                <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                  <GraduationCap size={16} className="text-muted-foreground shrink-0" />
                  <input
                    id="stu-headline"
                    type="text"
                    value={headline}
                    onChange={(e) => setHeadline(e.target.value)}
                    placeholder="MCA Graduate / Developer"
                    className="w-full bg-transparent text-sm outline-none"
                  />
                </div>
              </div>

              <div className="space-y-1.5">
                <label htmlFor="stu-location" className="text-sm font-medium block">
                  City / Location
                </label>
                <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                  <MapPin size={16} className="text-muted-foreground shrink-0" />
                  <input
                    id="stu-location"
                    type="text"
                    value={location}
                    onChange={(e) => setLocation(e.target.value)}
                    placeholder="Bengaluru"
                    className="w-full bg-transparent text-sm outline-none"
                  />
                </div>
              </div>
            </div>

            <div className="space-y-1.5">
              <label htmlFor="stu-password" className="text-sm font-medium block">
                Password *
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <Lock size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="stu-password"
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
              <label htmlFor="stu-password-confirm" className="text-sm font-medium block">
                Confirm Password *
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <Lock size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="stu-password-confirm"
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
                  <Loader2 size={16} className="animate-spin" /> Creating account…
                </>
              ) : (
                <>
                  Create Job Seeker Account <ArrowRight size={16} />
                </>
              )}
            </Button>
          </form>

          <div className="border-t border-border pt-4 text-center text-xs text-muted-foreground space-y-1.5">
            <p>
              Already have an account?{" "}
              <Link to="/login" className="text-primary font-medium hover:underline">
                Sign in
              </Link>
            </p>
            <p>
              Are you hiring?{" "}
              <Link to="/register/employer" className="text-primary font-medium hover:underline">
                Register as an Employer instead
              </Link>
            </p>
          </div>
        </div>
      </main>
    </div>
  );
}
