import { Link, createFileRoute, useNavigate } from "@tanstack/react-router";
import {
  ArrowRight,
  Building2,
  Globe,
  Loader2,
  Lock,
  Mail,
  MapPin,
  User,
} from "lucide-react";
import { useEffect, useState, type FormEvent } from "react";
import { Brand } from "@/components/careerbridge/brand";
import { ThemeToggle } from "@/components/careerbridge/theme-toggle";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";
import { apiErrorMessage, apiFieldErrors } from "@/services/api-client";
import { getDashboardPathForRole } from "@/services/auth-api";

export const Route = createFileRoute("/register/employer")({
  head: () => ({
    meta: [{ title: "Employer Registration | CareerBridge" }],
  }),
  component: EmployerRegisterPage,
});

function EmployerRegisterPage() {
  const { user, isLoading, register } = useAuth();
  const navigate = useNavigate();

  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [companyName, setCompanyName] = useState("");
  const [industry, setIndustry] = useState("");
  const [location, setLocation] = useState("");
  const [websiteUrl, setWebsiteUrl] = useState("");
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
        role: "employer",
        company_name: companyName.trim(),
        industry: industry.trim() || undefined,
        location: location.trim() || undefined,
        website_url: websiteUrl.trim() || undefined,
        password,
        password_confirmation: passwordConfirmation,
      });
      setSuccessMessage("Employer account created! Redirecting you to Sign In…");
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
              <Link to="/register/student">Student Sign Up</Link>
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
            <span className="section-eyebrow">EMPLOYER ACCOUNT</span>
            <h1 className="text-2xl font-bold tracking-tight">Register Your Company</h1>
            <p className="text-sm text-muted-foreground">
              Publish vacancies, review resumes, and manage candidates inside CareerBridge.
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
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <label htmlFor="emp-name" className="text-sm font-medium block">
                  Your Name *
                </label>
                <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                  <User size={16} className="text-muted-foreground shrink-0" />
                  <input
                    id="emp-name"
                    type="text"
                    required
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    placeholder="Priya Nair"
                    className="w-full bg-transparent text-sm outline-none"
                  />
                </div>
                {fieldErrors["name"]?.[0] && (
                  <p className="text-xs text-destructive">{fieldErrors["name"][0]}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <label htmlFor="emp-email" className="text-sm font-medium block">
                  Work Email *
                </label>
                <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                  <Mail size={16} className="text-muted-foreground shrink-0" />
                  <input
                    id="emp-email"
                    type="email"
                    required
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    placeholder="hr@company.com"
                    className="w-full bg-transparent text-sm outline-none"
                  />
                </div>
                {fieldErrors["email"]?.[0] && (
                  <p className="text-xs text-destructive">{fieldErrors["email"][0]}</p>
                )}
              </div>
            </div>

            <div className="space-y-1.5">
              <label htmlFor="emp-company" className="text-sm font-medium block">
                Company Name *
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <Building2 size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="emp-company"
                  type="text"
                  required
                  value={companyName}
                  onChange={(e) => setCompanyName(e.target.value)}
                  placeholder="Acme Solutions Pvt Ltd"
                  className="w-full bg-transparent text-sm outline-none"
                />
              </div>
              {fieldErrors["company_name"]?.[0] && (
                <p className="text-xs text-destructive">{fieldErrors["company_name"][0]}</p>
              )}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <label htmlFor="emp-industry" className="text-sm font-medium block">
                  Industry
                </label>
                <input
                  id="emp-industry"
                  type="text"
                  value={industry}
                  onChange={(e) => setIndustry(e.target.value)}
                  placeholder="Software & IT"
                  className="w-full border border-border rounded-md px-3 py-2 bg-background text-sm outline-none"
                />
              </div>

              <div className="space-y-1.5">
                <label htmlFor="emp-location" className="text-sm font-medium block">
                  Headquarters / City
                </label>
                <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                  <MapPin size={16} className="text-muted-foreground shrink-0" />
                  <input
                    id="emp-location"
                    type="text"
                    value={location}
                    onChange={(e) => setLocation(e.target.value)}
                    placeholder="Hyderabad"
                    className="w-full bg-transparent text-sm outline-none"
                  />
                </div>
              </div>
            </div>

            <div className="space-y-1.5">
              <label htmlFor="emp-website" className="text-sm font-medium block">
                Company Website
              </label>
              <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                <Globe size={16} className="text-muted-foreground shrink-0" />
                <input
                  id="emp-website"
                  type="url"
                  value={websiteUrl}
                  onChange={(e) => setWebsiteUrl(e.target.value)}
                  placeholder="https://company.com"
                  className="w-full bg-transparent text-sm outline-none"
                />
              </div>
              {fieldErrors["website_url"]?.[0] && (
                <p className="text-xs text-destructive">{fieldErrors["website_url"][0]}</p>
              )}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <label htmlFor="emp-password" className="text-sm font-medium block">
                  Password *
                </label>
                <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                  <Lock size={16} className="text-muted-foreground shrink-0" />
                  <input
                    id="emp-password"
                    type="password"
                    required
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    placeholder="Strong password"
                    className="w-full bg-transparent text-sm outline-none"
                  />
                </div>
                {fieldErrors["password"]?.[0] && (
                  <p className="text-xs text-destructive">{fieldErrors["password"][0]}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <label htmlFor="emp-password-confirm" className="text-sm font-medium block">
                  Confirm Password *
                </label>
                <div className="flex items-center gap-2 border border-border rounded-md px-3 py-2 bg-background">
                  <Lock size={16} className="text-muted-foreground shrink-0" />
                  <input
                    id="emp-password-confirm"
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
            </div>

            <Button type="submit" className="w-full" disabled={submitting}>
              {submitting ? (
                <>
                  <Loader2 size={16} className="animate-spin" /> Creating employer account…
                </>
              ) : (
                <>
                  Create Employer Account <ArrowRight size={16} />
                </>
              )}
            </Button>
          </form>

          <div className="border-t border-border pt-4 text-center text-xs text-muted-foreground space-y-1.5">
            <p>
              Already registered?{" "}
              <Link to="/login" className="text-primary font-medium hover:underline">
                Sign in
              </Link>
            </p>
            <p>
              Looking for a job?{" "}
              <Link to="/register/student" className="text-primary font-medium hover:underline">
                Register as a Job Seeker instead
              </Link>
            </p>
          </div>
        </div>
      </main>
    </div>
  );
}
