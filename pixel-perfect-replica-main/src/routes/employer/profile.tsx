import { createFileRoute } from "@tanstack/react-router";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Loader2, Save, WifiOff } from "lucide-react";
import { useEffect, useState, type FormEvent } from "react";
import { EmployerNav } from "@/components/careerbridge/employer-nav";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";
import { apiErrorMessage, apiFieldErrors } from "@/services/api-client";
import { employerApi } from "@/services/employer-api";

export const Route = createFileRoute("/employer/profile")({
  head: () => ({
    meta: [{ title: "Company Profile | CareerBridge" }],
  }),
  component: EmployerProfilePage,
});

const SIZES = ["", "1-10", "11-50", "51-200", "201-500", "500+"];

function EmployerProfileContent() {
  const { refreshSession } = useAuth();
  const queryClient = useQueryClient();
  const [ready, setReady] = useState(false);

  const [name, setName] = useState("");
  const [companyName, setCompanyName] = useState("");
  const [industry, setIndustry] = useState("");
  const [companySize, setCompanySize] = useState("");
  const [websiteUrl, setWebsiteUrl] = useState("");
  const [location, setLocation] = useState("");
  const [description, setDescription] = useState("");

  const [saving, setSaving] = useState(false);
  const [saveMessage, setSaveMessage] = useState<string | null>(null);
  const [saveError, setSaveError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

  useEffect(() => {
    setReady(true);
  }, []);

  const profileQuery = useQuery({
    queryKey: ["employer-profile"],
    queryFn: employerApi.getProfile,
    enabled: ready,
    retry: false,
  });

  useEffect(() => {
    const p = profileQuery.data;
    if (!p) return;
    setName(p.name ?? "");
    setCompanyName(p.company_name ?? "");
    setIndustry(p.industry ?? "");
    setCompanySize(p.company_size ?? "");
    setWebsiteUrl(p.website_url ?? "");
    setLocation(p.location ?? "");
    setDescription(p.description ?? "");
  }, [profileQuery.data]);

  const handleSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setSaving(true);
    setSaveMessage(null);
    setSaveError(null);
    setFieldErrors({});

    try {
      await employerApi.updateProfile({
        name: name.trim(),
        company_name: companyName.trim(),
        industry: industry.trim() || undefined,
        company_size: companySize || undefined,
        website_url: websiteUrl.trim() || undefined,
        location: location.trim() || undefined,
        description: description.trim() || undefined,
      });
      await queryClient.invalidateQueries({ queryKey: ["employer-profile"] });
      await queryClient.invalidateQueries({ queryKey: ["employer-dashboard"] });
      await refreshSession();
      setSaveMessage("Company profile updated successfully.");
    } catch (err) {
      setSaveError(apiErrorMessage(err));
      setFieldErrors(apiFieldErrors(err));
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="min-h-screen bg-background text-foreground">
      <EmployerNav active="profile" />

      <main className="page-width content-section space-y-6">
        <div>
          <span className="section-eyebrow">COMPANY IDENTITY</span>
          <h1 className="text-2xl font-bold tracking-tight mt-1">Manage Company Profile</h1>
        </div>

        {!ready || profileQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading company profile…
          </div>
        ) : profileQuery.isError ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load company profile</h2>
            <p>{apiErrorMessage(profileQuery.error)}</p>
          </div>
        ) : (
          <form onSubmit={(e) => void handleSubmit(e)} className="job-card p-6 space-y-4">
            {saveError && (
              <div
                role="alert"
                className="rounded-md border border-destructive/30 bg-destructive/5 px-3.5 py-2.5 text-sm text-destructive"
              >
                {saveError}
              </div>
            )}
            {saveMessage && (
              <div
                role="status"
                className="rounded-md border border-primary/30 bg-accent px-3.5 py-2.5 text-sm"
              >
                {saveMessage}
              </div>
            )}

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <label htmlFor="ep-name" className="text-sm font-medium block">
                  Contact Name *
                </label>
                <input
                  id="ep-name"
                  required
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
                {fieldErrors["name"]?.[0] && (
                  <p className="text-xs text-destructive">{fieldErrors["name"][0]}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <label htmlFor="ep-company" className="text-sm font-medium block">
                  Company Name *
                </label>
                <input
                  id="ep-company"
                  required
                  value={companyName}
                  onChange={(e) => setCompanyName(e.target.value)}
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
                {fieldErrors["company_name"]?.[0] && (
                  <p className="text-xs text-destructive">{fieldErrors["company_name"][0]}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <label htmlFor="ep-industry" className="text-sm font-medium block">
                  Industry
                </label>
                <input
                  id="ep-industry"
                  value={industry}
                  onChange={(e) => setIndustry(e.target.value)}
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
              </div>

              <div className="space-y-1.5">
                <label htmlFor="ep-size" className="text-sm font-medium block">
                  Company Size
                </label>
                <select
                  id="ep-size"
                  value={companySize}
                  onChange={(e) => setCompanySize(e.target.value)}
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                >
                  {SIZES.map((s) => (
                    <option key={s} value={s}>
                      {s === "" ? "Not specified" : `${s} employees`}
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1.5">
                <label htmlFor="ep-website" className="text-sm font-medium block">
                  Website URL
                </label>
                <input
                  id="ep-website"
                  type="url"
                  value={websiteUrl}
                  onChange={(e) => setWebsiteUrl(e.target.value)}
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
                {fieldErrors["website_url"]?.[0] && (
                  <p className="text-xs text-destructive">{fieldErrors["website_url"][0]}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <label htmlFor="ep-location" className="text-sm font-medium block">
                  Location
                </label>
                <input
                  id="ep-location"
                  value={location}
                  onChange={(e) => setLocation(e.target.value)}
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
              </div>
            </div>

            <div className="space-y-1.5">
              <label htmlFor="ep-desc" className="text-sm font-medium block">
                Company Description
              </label>
              <textarea
                id="ep-desc"
                rows={4}
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
              />
            </div>

            <div className="flex justify-end">
              <Button type="submit" disabled={saving}>
                {saving ? (
                  <>
                    <Loader2 size={16} className="animate-spin" /> Saving…
                  </>
                ) : (
                  <>
                    <Save size={16} /> Save Profile
                  </>
                )}
              </Button>
            </div>
          </form>
        )}
      </main>
    </div>
  );
}

function EmployerProfilePage() {
  return (
    <ProtectedRoute allowedRoles={["employer"]}>
      <EmployerProfileContent />
    </ProtectedRoute>
  );
}
