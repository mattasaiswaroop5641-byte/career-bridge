import type { CSSProperties } from "react";
import { Link } from "@tanstack/react-router";
import { ArrowRight, BriefcaseBusiness, MapPin } from "lucide-react";
import { Button } from "@/components/ui/button";
import { formatJobSourceLabel, validateExternalApplicationUrl } from "@/lib/job-navigation";
import type { Job } from "@/types/careerbridge";

export function safeExternalUrl(url?: string): string | undefined {
  return validateExternalApplicationUrl(url);
}

export function JobCard({ job, index = 0 }: { job: Job; index?: number }) {
  const companyLabel = job.company_name || job.company;
  const sourceLabel = formatJobSourceLabel(job.source);
  const jobId = String(job.id);
  const staggerStyle = { "--stagger-index": Math.min(index, 12) } as CSSProperties;

  return (
    <article
      className="job-card cb-stagger-item group flex flex-col justify-between"
      style={staggerStyle}
    >
      <div>
        <div className="flex items-center justify-between gap-3">
          <span className="company-mark">
            <BriefcaseBusiness size={22} />
          </span>
          <span className="source-badge">{sourceLabel}</span>
        </div>
        <h3>
          <Link
            to="/jobs/$id"
            params={{ id: jobId }}
            className="text-foreground hover:text-primary transition-colors no-underline"
          >
            {job.title}
          </Link>
        </h3>
        <p className="company-name">{companyLabel}</p>
        <div className="job-meta">
          <span>
            <MapPin size={14} />
            {job.location}
          </span>
          <span>
            <BriefcaseBusiness size={14} />
            {job.job_type}
          </span>
        </div>
      </div>
      <div className="job-card-bottom">
        <span>{job.salary || "Salary not provided"}</span>
        <Button asChild variant="link" size="sm">
          <Link to="/jobs/$id" params={{ id: jobId }} className="inline-flex items-center gap-1">
            View Details{" "}
            <ArrowRight className="transition-transform duration-200 group-hover:translate-x-1" />
          </Link>
        </Button>
      </div>
    </article>
  );
}
