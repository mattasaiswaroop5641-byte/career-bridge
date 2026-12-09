import type { ApplicationMatchDetails } from "@/types/careerbridge";
import { Award, CheckCircle2, FileText, Sparkles, XCircle } from "lucide-react";

interface MatchScoreBadgeProps {
  score: number | null | undefined;
}

export function getMatchScoreTone(score: number): {
  badgeClass: string;
  barClass: string;
  label: string;
} {
  if (score >= 75) {
    return {
      badgeClass:
        "border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300",
      barClass: "bg-emerald-600",
      label: "Strong Match",
    };
  }
  if (score >= 45) {
    return {
      badgeClass:
        "border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-300",
      barClass: "bg-amber-500",
      label: "Moderate Match",
    };
  }
  return {
    badgeClass:
      "border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-300",
    barClass: "bg-rose-500",
    label: "Low Match",
  };
}

export function MatchScoreBadge({ score }: MatchScoreBadgeProps) {
  if (score === null || score === undefined) {
    return (
      <span className="inline-flex items-center rounded-full border border-border bg-secondary px-2.5 py-0.5 text-xs font-medium text-muted-foreground">
        Score N/A
      </span>
    );
  }

  const tone = getMatchScoreTone(score);
  return (
    <span
      className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-semibold ${tone.badgeClass}`}
    >
      <Sparkles size={12} />
      {score}% Match
    </span>
  );
}

interface MatchScoreBreakdownProps {
  score: number | null | undefined;
  details: ApplicationMatchDetails | null | undefined;
  compact?: boolean;
}

export function MatchScoreBreakdown({
  score,
  details,
  compact = false,
}: MatchScoreBreakdownProps) {
  if (score === null || score === undefined) {
    return null;
  }

  const tone = getMatchScoreTone(score);

  return (
    <div className="cb-animate-in rounded-lg border border-border bg-background/70 p-4 space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-2">
          <Sparkles size={16} className="text-primary" />
          <span className="text-sm font-semibold text-foreground">
            Resume-to-Job Match Score
          </span>
          <span
            className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold ${tone.badgeClass}`}
          >
            {score}% · {tone.label}
          </span>
        </div>
        {details && (
          <span className="text-xs text-muted-foreground flex items-center gap-1">
            <FileText size={12} />
            {details.resume_text_extracted
              ? "Resume parsed"
              : details.resume_included
                ? "Resume attached"
                : "Profile scored"}
            {details.achievements_count > 0 && (
              <>
                {" · "}
                <Award size={12} />
                {details.achievements_count} achievement
                {details.achievements_count === 1 ? "" : "s"}
              </>
            )}
          </span>
        )}
      </div>

      <div className="h-2 w-full rounded-full bg-secondary overflow-hidden">
        <div
          className={`h-full transition-all duration-500 ease-out ${tone.barClass}`}
          style={{ width: `${Math.min(100, Math.max(0, score))}%` }}
        />
      </div>

      {details && (
        <>
          <p className="text-xs text-muted-foreground">{details.summary}</p>

          {!compact && (
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
              <div className="rounded border border-border bg-card px-2.5 py-1.5">
                <span className="text-muted-foreground">Skills alignment:</span>{" "}
                <span className="font-semibold">{details.skills_score}/60</span>
              </div>
              <div className="rounded border border-border bg-card px-2.5 py-1.5">
                <span className="text-muted-foreground">Role keywords:</span>{" "}
                <span className="font-semibold">{details.keywords_score}/25</span>
              </div>
              <div className="rounded border border-border bg-card px-2.5 py-1.5">
                <span className="text-muted-foreground">Exp & achievements:</span>{" "}
                <span className="font-semibold">{details.experience_achievements_score}/15</span>
              </div>
            </div>
          )}

          {(details.matched_skills.length > 0 || details.missing_skills.length > 0) && (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
              {details.matched_skills.length > 0 && (
                <div className="space-y-1">
                  <div className="font-medium text-emerald-700 dark:text-emerald-300 flex items-center gap-1">
                    <CheckCircle2 size={13} /> Matched Skills ({details.matched_skills.length})
                  </div>
                  <div className="flex flex-wrap gap-1.5">
                    {details.matched_skills.map((skill) => (
                      <span
                        key={skill}
                        className="rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
                      >
                        {skill}
                      </span>
                    ))}
                  </div>
                </div>
              )}

              {details.missing_skills.length > 0 && (
                <div className="space-y-1">
                  <div className="font-medium text-rose-700 dark:text-rose-300 flex items-center gap-1">
                    <XCircle size={13} /> Missing / Unlisted Skills ({details.missing_skills.length})
                  </div>
                  <div className="flex flex-wrap gap-1.5">
                    {details.missing_skills.map((skill) => (
                      <span
                        key={skill}
                        className="rounded-md border border-rose-200 bg-rose-50 px-2 py-0.5 text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-300"
                      >
                        {skill}
                      </span>
                    ))}
                  </div>
                </div>
              )}
            </div>
          )}
        </>
      )}
    </div>
  );
}
