import { createFileRoute } from "@tanstack/react-router";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Download, Loader2, Paperclip, Plus, Save, Trash2, WifiOff } from "lucide-react";
import { useEffect, useState, type FormEvent } from "react";
import { ProtectedRoute } from "@/components/careerbridge/protected-route";
import { StudentNav } from "@/components/careerbridge/student-nav";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";
import { apiErrorMessage, apiFieldErrors } from "@/services/api-client";
import { studentApi } from "@/services/student-api";
import type { StudentAchievementEntry, StudentEducationEntry } from "@/types/careerbridge";

export const Route = createFileRoute("/student/profile")({
  head: () => ({
    meta: [{ title: "My Profile | CareerBridge" }],
  }),
  component: StudentProfilePage,
});

const JOB_TYPES = ["full-time", "part-time", "internship", "contract", "remote", "freelance"];

function StudentProfileContent() {
  const { refreshSession } = useAuth();
  const queryClient = useQueryClient();
  const [ready, setReady] = useState(false);

  const [name, setName] = useState("");
  const [headline, setHeadline] = useState("");
  const [phone, setPhone] = useState("");
  const [location, setLocation] = useState("");
  const [bio, setBio] = useState("");
  const [experienceYears, setExperienceYears] = useState("0");
  const [skillsText, setSkillsText] = useState("");
  const [preferredTypes, setPreferredTypes] = useState<string[]>([]);
  const [education, setEducation] = useState<StudentEducationEntry[]>([]);
  const [achievements, setAchievements] = useState<StudentAchievementEntry[]>([]);
  const [portfolioUrl, setPortfolioUrl] = useState("");
  const [linkedinUrl, setLinkedinUrl] = useState("");
  const [githubUrl, setGithubUrl] = useState("");

  const [saving, setSaving] = useState(false);
  const [uploadingAchIdx, setUploadingAchIdx] = useState<number | null>(null);
  const [saveMessage, setSaveMessage] = useState<string | null>(null);
  const [saveError, setSaveError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

  useEffect(() => {
    setReady(true);
  }, []);

  const profileQuery = useQuery({
    queryKey: ["student-profile"],
    queryFn: studentApi.getProfile,
    enabled: ready,
    retry: false,
  });

  useEffect(() => {
    const p = profileQuery.data;
    if (!p) return;
    setName(p.name ?? "");
    setHeadline(p.headline ?? "");
    setPhone(p.phone ?? "");
    setLocation(p.location ?? "");
    setBio(p.bio ?? "");
    setExperienceYears(String(p.experience_years ?? 0));
    setSkillsText((p.skills ?? []).join(", "));
    setPreferredTypes(p.preferred_job_types ?? []);
    setEducation(p.education ?? []);
    setAchievements(p.achievements ?? []);
    setPortfolioUrl(p.portfolio_url ?? "");
    setLinkedinUrl(p.linkedin_url ?? "");
    setGithubUrl(p.github_url ?? "");
  }, [profileQuery.data]);

  const toggleJobType = (jt: string) => {
    setPreferredTypes((prev) =>
      prev.includes(jt) ? prev.filter((item) => item !== jt) : [...prev, jt],
    );
  };

  const addEducation = () => {
    setEducation((prev) => [
      ...prev,
      { degree: "", institution: "", field: "", graduation_year: "" },
    ]);
  };

  const updateEducation = (idx: number, field: keyof StudentEducationEntry, value: string) => {
    setEducation((prev) =>
      prev.map((entry, i) => (i === idx ? { ...entry, [field]: value } : entry)),
    );
  };

  const removeEducation = (idx: number) => {
    setEducation((prev) => prev.filter((_, i) => i !== idx));
  };

  const addAchievement = () => {
    setAchievements((prev) => [
      ...prev,
      { title: "", issuer: "", year: "", description: "" },
    ]);
  };

  const updateAchievement = (idx: number, field: keyof StudentAchievementEntry, value: string) => {
    setAchievements((prev) =>
      prev.map((entry, i) => (i === idx ? { ...entry, [field]: value } : entry)),
    );
  };

  const removeAchievement = (idx: number) => {
    setAchievements((prev) => prev.filter((_, i) => i !== idx));
  };

  const handleAchievementFileChange = async (idx: number, file: File | null) => {
    if (!file) return;
    setUploadingAchIdx(idx);
    setSaveError(null);
    setSaveMessage(null);
    try {
      const uploaded = await studentApi.uploadAchievementFile(file);
      setAchievements((prev) =>
        prev.map((entry, i) =>
          i === idx
            ? {
                ...entry,
                attachment_filename: uploaded.attachment_filename,
                attachment_stored_name: uploaded.attachment_stored_name,
                attachment_mime: uploaded.attachment_mime,
                attachment_size: uploaded.attachment_size,
              }
            : entry,
        ),
      );
      setSaveMessage(`Uploaded certificate "${uploaded.attachment_filename}". Click Save Profile to persist.`);
    } catch (err) {
      setSaveError(apiErrorMessage(err));
    } finally {
      setUploadingAchIdx(null);
    }
  };

  const handleClearAchievementFile = (idx: number) => {
    setAchievements((prev) =>
      prev.map((entry, i) =>
        i === idx
          ? {
              ...entry,
              attachment_filename: null,
              attachment_stored_name: null,
              attachment_mime: null,
              attachment_size: null,
            }
          : entry,
      ),
    );
  };

  const handleSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setSaveMessage(null);
    setSaveError(null);
    setFieldErrors({});
    setSaving(true);

    const parsedSkills = skillsText
      .split(",")
      .map((s) => s.trim())
      .filter(Boolean);

    try {
      await studentApi.updateProfile({
        name: name.trim(),
        headline: headline.trim() || undefined,
        phone: phone.trim() || undefined,
        location: location.trim() || undefined,
        bio: bio.trim() || undefined,
        experience_years: Number(experienceYears) || 0,
        skills: parsedSkills,
        preferred_job_types: preferredTypes,
        education: education.filter((ed) => ed.degree.trim() && ed.institution.trim()),
        achievements: achievements
          .filter((ach) => ach.title.trim())
          .map((ach) => ({
            title: ach.title.trim(),
            issuer: ach.issuer?.trim() || null,
            year: ach.year?.trim() || null,
            description: ach.description?.trim() || null,
            attachment_filename: ach.attachment_filename || null,
            attachment_stored_name: ach.attachment_stored_name || null,
            attachment_mime: ach.attachment_mime || null,
            attachment_size: ach.attachment_size ?? null,
          })),
        portfolio_url: portfolioUrl.trim() || undefined,
        linkedin_url: linkedinUrl.trim() || undefined,
        github_url: githubUrl.trim() || undefined,
      });
      await queryClient.invalidateQueries({ queryKey: ["student-profile"] });
      await queryClient.invalidateQueries({ queryKey: ["student-dashboard"] });
      await refreshSession();
      setSaveMessage("Profile saved successfully.");
    } catch (err) {
      setSaveError(apiErrorMessage(err));
      setFieldErrors(apiFieldErrors(err));
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="min-h-screen bg-background text-foreground">
      <StudentNav active="profile" />

      <main className="page-width content-section space-y-6">
        <div>
          <span className="section-eyebrow">CANDIDATE PROFILE</span>
          <h1 className="text-2xl font-bold tracking-tight mt-1">Manage Your Profile</h1>
        </div>

        {!ready || profileQuery.isFetching ? (
          <div className="job-card p-8 flex items-center justify-center gap-2 text-sm text-muted-foreground">
            <Loader2 size={18} className="animate-spin" /> Loading profile…
          </div>
        ) : profileQuery.isError ? (
          <div className="jobs-state" role="status">
            <span className="state-icon">
              <WifiOff size={26} />
            </span>
            <h2>Unable to load profile</h2>
            <p>{apiErrorMessage(profileQuery.error)}</p>
            <Button variant="outline" onClick={() => void profileQuery.refetch()}>
              Try Again
            </Button>
          </div>
        ) : (
          <form onSubmit={(e) => void handleSubmit(e)} className="job-card p-6 space-y-5">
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
                <label htmlFor="prof-name" className="text-sm font-medium block">
                  Full Name *
                </label>
                <input
                  id="prof-name"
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
                <label htmlFor="prof-headline" className="text-sm font-medium block">
                  Headline
                </label>
                <input
                  id="prof-headline"
                  value={headline}
                  onChange={(e) => setHeadline(e.target.value)}
                  placeholder="MCA Graduate · Full-Stack Developer"
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
              </div>

              <div className="space-y-1.5">
                <label htmlFor="prof-phone" className="text-sm font-medium block">
                  Phone Number
                </label>
                <input
                  id="prof-phone"
                  value={phone}
                  onChange={(e) => setPhone(e.target.value)}
                  placeholder="+91 98765 43210"
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
                {fieldErrors["phone"]?.[0] && (
                  <p className="text-xs text-destructive">{fieldErrors["phone"][0]}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <label htmlFor="prof-location" className="text-sm font-medium block">
                  Location
                </label>
                <input
                  id="prof-location"
                  value={location}
                  onChange={(e) => setLocation(e.target.value)}
                  placeholder="Bengaluru, India"
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
              </div>

              <div className="space-y-1.5">
                <label htmlFor="prof-exp" className="text-sm font-medium block">
                  Experience (Years)
                </label>
                <input
                  id="prof-exp"
                  type="number"
                  step="0.5"
                  min="0"
                  max="60"
                  value={experienceYears}
                  onChange={(e) => setExperienceYears(e.target.value)}
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
              </div>

              <div className="space-y-1.5">
                <label htmlFor="prof-skills" className="text-sm font-medium block">
                  Skills (comma-separated)
                </label>
                <input
                  id="prof-skills"
                  value={skillsText}
                  onChange={(e) => setSkillsText(e.target.value)}
                  placeholder="PHP, MySQL, React, TypeScript"
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
              </div>
            </div>

            <div className="space-y-1.5">
              <label htmlFor="prof-bio" className="text-sm font-medium block">
                Professional Summary
              </label>
              <textarea
                id="prof-bio"
                rows={4}
                value={bio}
                onChange={(e) => setBio(e.target.value)}
                placeholder="Summarize your technical background, projects, and career interests…"
                className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
              />
            </div>

            <div className="space-y-2">
              <span className="text-sm font-medium block">Preferred Job Types</span>
              <div className="flex flex-wrap gap-2">
                {JOB_TYPES.map((jt) => (
                  <label
                    key={jt}
                    className="inline-flex items-center gap-1.5 text-sm border border-border rounded-md px-3 py-1.5 cursor-pointer"
                  >
                    <input
                      type="checkbox"
                      checked={preferredTypes.includes(jt)}
                      onChange={() => toggleJobType(jt)}
                    />
                    <span className="capitalize">{jt}</span>
                  </label>
                ))}
              </div>
            </div>

            <div className="space-y-3">
              <div className="flex items-center justify-between">
                <span className="text-sm font-medium">Education</span>
                <Button type="button" variant="outline" size="sm" onClick={addEducation}>
                  <Plus size={14} /> Add Education
                </Button>
              </div>
              {education.map((entry, idx) => (
                <div
                  key={idx}
                  className="grid grid-cols-1 md:grid-cols-4 gap-2 p-3 border border-border rounded-md bg-secondary/20"
                >
                  <input
                    value={entry.degree}
                    onChange={(e) => updateEducation(idx, "degree", e.target.value)}
                    placeholder="Degree (e.g., MCA)"
                    className="border border-border rounded-md px-2.5 py-1.5 text-sm bg-background"
                  />
                  <input
                    value={entry.institution}
                    onChange={(e) => updateEducation(idx, "institution", e.target.value)}
                    placeholder="Institution"
                    className="border border-border rounded-md px-2.5 py-1.5 text-sm bg-background"
                  />
                  <input
                    value={entry.field ?? ""}
                    onChange={(e) => updateEducation(idx, "field", e.target.value)}
                    placeholder="Field of Study"
                    className="border border-border rounded-md px-2.5 py-1.5 text-sm bg-background"
                  />
                  <div className="flex gap-2">
                    <input
                      value={entry.graduation_year ?? ""}
                      onChange={(e) => updateEducation(idx, "graduation_year", e.target.value)}
                      placeholder="Year"
                      className="w-full border border-border rounded-md px-2.5 py-1.5 text-sm bg-background"
                    />
                    <Button
                      type="button"
                      variant="outline"
                      size="icon"
                      onClick={() => removeEducation(idx)}
                      aria-label="Remove education entry"
                    >
                      <Trash2 size={15} />
                    </Button>
                  </div>
                </div>
              ))}
            </div>

            <div className="space-y-3">
              <div className="flex items-center justify-between">
                <label className="text-sm font-medium block">
                  Achievements &amp; Certifications
                </label>
                <Button type="button" variant="outline" size="sm" onClick={addAchievement}>
                  <Plus size={14} /> Add Achievement
                </Button>
              </div>
              {fieldErrors["achievements"]?.[0] && (
                <p className="text-xs text-destructive">{fieldErrors["achievements"][0]}</p>
              )}
              {achievements.length === 0 && (
                <p className="text-xs text-muted-foreground">
                  Highlight awards, hackathons, certifications, or key project milestones. These are shared with employers and factored into your application match score.
                </p>
              )}
              {achievements.map((entry, idx) => (
                <div
                  key={idx}
                  className="space-y-2.5 p-3 rounded-md border border-border bg-secondary/20"
                >
                  <div className="grid grid-cols-1 md:grid-cols-4 gap-2.5">
                    <input
                      value={entry.title}
                      onChange={(e) => updateAchievement(idx, "title", e.target.value)}
                      placeholder="Achievement / Certification Title"
                      className="md:col-span-2 border border-border rounded-md px-2.5 py-1.5 text-sm bg-background"
                    />
                    <input
                      value={entry.issuer ?? ""}
                      onChange={(e) => updateAchievement(idx, "issuer", e.target.value)}
                      placeholder="Issuer / Organization"
                      className="border border-border rounded-md px-2.5 py-1.5 text-sm bg-background"
                    />
                    <div className="flex gap-2">
                      <input
                        value={entry.year ?? ""}
                        onChange={(e) => updateAchievement(idx, "year", e.target.value)}
                        placeholder="Year"
                        className="w-full border border-border rounded-md px-2.5 py-1.5 text-sm bg-background"
                      />
                      <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        onClick={() => removeAchievement(idx)}
                        aria-label="Remove achievement entry"
                      >
                        <Trash2 size={15} />
                      </Button>
                    </div>
                  </div>
                  <input
                    value={entry.description ?? ""}
                    onChange={(e) => updateAchievement(idx, "description", e.target.value)}
                    placeholder="Brief impact or credential summary (optional)"
                    className="w-full border border-border rounded-md px-2.5 py-1.5 text-sm bg-background"
                  />
                  <div className="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs">
                    <div className="flex flex-wrap items-center gap-2">
                      <label className="inline-flex items-center gap-1.5 cursor-pointer rounded-md border border-border bg-background px-2.5 py-1.5 font-medium hover:bg-secondary/60">
                        <Paperclip size={13} />
                        {uploadingAchIdx === idx
                          ? "Uploading..."
                          : entry.attachment_stored_name
                            ? "Replace Proof File"
                            : "Attach Certificate / File (PDF, DOCX, PNG, JPG, TXT)"}
                        <input
                          type="file"
                          accept=".pdf,.docx,.png,.jpg,.jpeg,.txt"
                          className="sr-only"
                          disabled={uploadingAchIdx === idx}
                          onChange={(e) => {
                            const f = e.target.files?.[0] ?? null;
                            void handleAchievementFileChange(idx, f);
                            e.target.value = "";
                          }}
                        />
                      </label>
                      {entry.attachment_stored_name && (
                        <a
                          href={studentApi.getAchievementDownloadUrl(entry.attachment_stored_name)}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="inline-flex items-center gap-1 text-primary hover:underline font-medium"
                        >
                          <Download size={12} />
                          {entry.attachment_filename || "View file"}
                        </a>
                      )}
                    </div>
                    {entry.attachment_stored_name && (
                      <button
                        type="button"
                        onClick={() => handleClearAchievementFile(idx)}
                        className="text-muted-foreground hover:text-destructive underline"
                      >
                        Remove file
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div className="space-y-1.5">
                <label htmlFor="prof-portfolio" className="text-sm font-medium block">
                  Portfolio URL
                </label>
                <input
                  id="prof-portfolio"
                  type="url"
                  value={portfolioUrl}
                  onChange={(e) => setPortfolioUrl(e.target.value)}
                  placeholder="https://portfolio.dev"
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
                {fieldErrors["portfolio_url"]?.[0] && (
                  <p className="text-xs text-destructive">{fieldErrors["portfolio_url"][0]}</p>
                )}
              </div>
              <div className="space-y-1.5">
                <label htmlFor="prof-linkedin" className="text-sm font-medium block">
                  LinkedIn URL
                </label>
                <input
                  id="prof-linkedin"
                  type="url"
                  value={linkedinUrl}
                  onChange={(e) => setLinkedinUrl(e.target.value)}
                  placeholder="https://linkedin.com/in/..."
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
              </div>
              <div className="space-y-1.5">
                <label htmlFor="prof-github" className="text-sm font-medium block">
                  GitHub URL
                </label>
                <input
                  id="prof-github"
                  type="url"
                  value={githubUrl}
                  onChange={(e) => setGithubUrl(e.target.value)}
                  placeholder="https://github.com/..."
                  className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
                />
              </div>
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

function StudentProfilePage() {
  return (
    <ProtectedRoute allowedRoles={["student"]}>
      <StudentProfileContent />
    </ProtectedRoute>
  );
}
