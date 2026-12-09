import { useQuery } from "@tanstack/react-query";
import { Loader2, Save } from "lucide-react";
import { useEffect, useState, type FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { publicApi } from "@/services/public-api";
import type { EmployerJobItem, EmployerJobPayload } from "@/types/careerbridge";

interface EmployerJobFormProps {
  initial?: EmployerJobItem | undefined;
  defaultCompanyName?: string | undefined;
  submitLabel: string;
  submitting: boolean;
  errorMessage: string | null;
  fieldErrors: Record<string, string[]>;
  onSubmit: (payload: EmployerJobPayload) => Promise<void>;
}

const JOB_TYPES = ["full-time", "part-time", "internship", "contract", "remote", "freelance"];
const EXPERIENCE_LEVELS = ["", "fresher", "entry", "mid", "senior", "lead"];

export function EmployerJobForm({
  initial,
  defaultCompanyName,
  submitLabel,
  submitting,
  errorMessage,
  fieldErrors,
  onSubmit,
}: EmployerJobFormProps) {
  const [title, setTitle] = useState(initial?.title ?? "");
  const [companyName, setCompanyName] = useState(
    initial?.company_name ?? defaultCompanyName ?? "",
  );
  const [location, setLocation] = useState(initial?.location ?? "");
  const [description, setDescription] = useState(initial?.description ?? "");
  const [salaryMin, setSalaryMin] = useState(
    initial?.salary_min !== null && initial?.salary_min !== undefined
      ? String(initial.salary_min)
      : "",
  );
  const [salaryMax, setSalaryMax] = useState(
    initial?.salary_max !== null && initial?.salary_max !== undefined
      ? String(initial.salary_max)
      : "",
  );
  const [currency, setCurrency] = useState(initial?.currency ?? "INR");
  const [jobType, setJobType] = useState(initial?.job_type ?? "full-time");
  const [experienceLevel, setExperienceLevel] = useState(initial?.experience_level ?? "");
  const [categoryId, setCategoryId] = useState(
    initial?.category_id !== null && initial?.category_id !== undefined
      ? String(initial.category_id)
      : "",
  );
  const [skillsText, setSkillsText] = useState((initial?.skills ?? []).join(", "));
  const [requirementsText, setRequirementsText] = useState((initial?.requirements ?? []).join("\n"));
  const [benefitsText, setBenefitsText] = useState((initial?.benefits ?? []).join("\n"));

  const categoriesQuery = useQuery({
    queryKey: ["employer-form-categories"],
    queryFn: publicApi.categories,
    retry: false,
  });

  useEffect(() => {
    if (!categoryId && categoriesQuery.data && categoriesQuery.data.length > 0) {
      const first = categoriesQuery.data[0];
      if (first) setCategoryId(String(first.id));
    }
  }, [categoriesQuery.data, categoryId]);

  const handleSubmit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();

    const splitLines = (text: string) =>
      text
        .split("\n")
        .map((s) => s.trim())
        .filter(Boolean);

    const payload: EmployerJobPayload = {
      title: title.trim(),
      company_name: companyName.trim() || undefined,
      location: location.trim(),
      description: description.trim(),
      salary_min: salaryMin.trim() !== "" ? Number(salaryMin) : null,
      salary_max: salaryMax.trim() !== "" ? Number(salaryMax) : null,
      currency: currency.trim().toUpperCase() || "INR",
      job_type: jobType,
      experience_level: experienceLevel || undefined,
      category_id: Number(categoryId),
      skills: skillsText
        .split(",")
        .map((s) => s.trim())
        .filter(Boolean),
      requirements: splitLines(requirementsText),
      benefits: splitLines(benefitsText),
    };

    await onSubmit(payload);
  };

  return (
    <form onSubmit={(e) => void handleSubmit(e)} className="job-card p-6 space-y-5">
      {errorMessage && (
        <div
          role="alert"
          className="rounded-md border border-destructive/30 bg-destructive/5 px-3.5 py-2.5 text-sm text-destructive"
        >
          {errorMessage}
        </div>
      )}

      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div className="space-y-1.5">
          <label htmlFor="job-title" className="text-sm font-medium block">
            Job Title *
          </label>
          <input
            id="job-title"
            required
            value={title}
            onChange={(e) => setTitle(e.target.value)}
            placeholder="Junior PHP / React Developer"
            className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
          />
          {fieldErrors["title"]?.[0] && (
            <p className="text-xs text-destructive">{fieldErrors["title"][0]}</p>
          )}
        </div>

        <div className="space-y-1.5">
          <label htmlFor="job-company" className="text-sm font-medium block">
            Company Name *
          </label>
          <input
            id="job-company"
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
          <label htmlFor="job-location" className="text-sm font-medium block">
            Location *
          </label>
          <input
            id="job-location"
            required
            value={location}
            onChange={(e) => setLocation(e.target.value)}
            placeholder="Bengaluru / Remote"
            className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
          />
          {fieldErrors["location"]?.[0] && (
            <p className="text-xs text-destructive">{fieldErrors["location"][0]}</p>
          )}
        </div>

        <div className="space-y-1.5">
          <label htmlFor="job-category" className="text-sm font-medium block">
            Category *
          </label>
          <select
            id="job-category"
            required
            value={categoryId}
            onChange={(e) => setCategoryId(e.target.value)}
            className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
          >
            <option value="">Select category</option>
            {(categoriesQuery.data ?? []).map((cat) => (
              <option key={cat.id} value={String(cat.id)}>
                {cat.name}
              </option>
            ))}
          </select>
          {fieldErrors["category_id"]?.[0] && (
            <p className="text-xs text-destructive">{fieldErrors["category_id"][0]}</p>
          )}
        </div>

        <div className="space-y-1.5">
          <label htmlFor="job-type" className="text-sm font-medium block">
            Job Type *
          </label>
          <select
            id="job-type"
            required
            value={jobType}
            onChange={(e) => setJobType(e.target.value)}
            className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
          >
            {JOB_TYPES.map((jt) => (
              <option key={jt} value={jt}>
                {jt}
              </option>
            ))}
          </select>
        </div>

        <div className="space-y-1.5">
          <label htmlFor="job-exp" className="text-sm font-medium block">
            Experience Level
          </label>
          <select
            id="job-exp"
            value={experienceLevel}
            onChange={(e) => setExperienceLevel(e.target.value)}
            className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
          >
            {EXPERIENCE_LEVELS.map((lvl) => (
              <option key={lvl} value={lvl}>
                {lvl === "" ? "Not specified" : lvl}
              </option>
            ))}
          </select>
        </div>

        <div className="grid grid-cols-3 gap-2 md:col-span-2">
          <div className="space-y-1.5">
            <label htmlFor="job-sal-min" className="text-sm font-medium block">
              Min Salary
            </label>
            <input
              id="job-sal-min"
              type="number"
              min={0}
              value={salaryMin}
              onChange={(e) => setSalaryMin(e.target.value)}
              placeholder="400000"
              className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
            />
            {fieldErrors["salary_min"]?.[0] && (
              <p className="text-xs text-destructive">{fieldErrors["salary_min"][0]}</p>
            )}
          </div>
          <div className="space-y-1.5">
            <label htmlFor="job-sal-max" className="text-sm font-medium block">
              Max Salary
            </label>
            <input
              id="job-sal-max"
              type="number"
              min={0}
              value={salaryMax}
              onChange={(e) => setSalaryMax(e.target.value)}
              placeholder="700000"
              className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
            />
            {fieldErrors["salary_max"]?.[0] && (
              <p className="text-xs text-destructive">{fieldErrors["salary_max"][0]}</p>
            )}
          </div>
          <div className="space-y-1.5">
            <label htmlFor="job-currency" className="text-sm font-medium block">
              Currency
            </label>
            <input
              id="job-currency"
              maxLength={3}
              value={currency}
              onChange={(e) => setCurrency(e.target.value.toUpperCase())}
              placeholder="INR"
              className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
            />
          </div>
        </div>
      </div>

      <div className="space-y-1.5">
        <label htmlFor="job-desc" className="text-sm font-medium block">
          Job Description *
        </label>
        <textarea
          id="job-desc"
          required
          minLength={20}
          rows={5}
          value={description}
          onChange={(e) => setDescription(e.target.value)}
          placeholder="Describe responsibilities, tech stack, and role expectations (min 20 chars)…"
          className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
        />
        {fieldErrors["description"]?.[0] && (
          <p className="text-xs text-destructive">{fieldErrors["description"][0]}</p>
        )}
      </div>

      <div className="space-y-1.5">
        <label htmlFor="job-skills" className="text-sm font-medium block">
          Skills (comma-separated)
        </label>
        <input
          id="job-skills"
          value={skillsText}
          onChange={(e) => setSkillsText(e.target.value)}
          placeholder="PHP, MySQL, React, TypeScript"
          className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
        />
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div className="space-y-1.5">
          <label htmlFor="job-reqs" className="text-sm font-medium block">
            Requirements (one per line)
          </label>
          <textarea
            id="job-reqs"
            rows={4}
            value={requirementsText}
            onChange={(e) => setRequirementsText(e.target.value)}
            placeholder={"MCA / B.Tech in CS\n1+ year PHP/SQL experience"}
            className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
          />
        </div>

        <div className="space-y-1.5">
          <label htmlFor="job-benefits" className="text-sm font-medium block">
            Benefits (one per line)
          </label>
          <textarea
            id="job-benefits"
            rows={4}
            value={benefitsText}
            onChange={(e) => setBenefitsText(e.target.value)}
            placeholder={"Flexible hybrid schedule\nHealth insurance"}
            className="w-full border border-border rounded-md px-3 py-2 text-sm bg-background"
          />
        </div>
      </div>

      <div className="flex justify-end">
        <Button type="submit" disabled={submitting}>
          {submitting ? (
            <>
              <Loader2 size={16} className="animate-spin" /> Saving…
            </>
          ) : (
            <>
              <Save size={16} /> {submitLabel}
            </>
          )}
        </Button>
      </div>
    </form>
  );
}
