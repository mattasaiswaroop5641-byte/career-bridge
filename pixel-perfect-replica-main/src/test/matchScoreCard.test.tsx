import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import {
  MatchScoreBadge,
  MatchScoreBreakdown,
  getMatchScoreTone,
} from "@/components/MatchScoreCard";
import type { ApplicationMatchDetails } from "@/types/careerbridge";

describe("MatchScoreCard components", () => {
  it("computes color tone labels cleanly", () => {
    expect(getMatchScoreTone(84).label).toBe("Strong Match");
    expect(getMatchScoreTone(55).label).toBe("Moderate Match");
    expect(getMatchScoreTone(25).label).toBe("Low Match");
  });

  it("renders MatchScoreBadge with score or N/A fallback", () => {
    const { rerender } = render(<MatchScoreBadge score={82} />);
    expect(screen.getByText(/82% Match/i)).toBeInTheDocument();

    rerender(<MatchScoreBadge score={null} />);
    expect(screen.getByText(/Score N\/A/i)).toBeInTheDocument();
  });

  it("renders full MatchScoreBreakdown with matched/missing skills and achievements count", () => {
    const details: ApplicationMatchDetails = {
      score: 78,
      skills_score: 45,
      keywords_score: 20,
      experience_achievements_score: 13,
      matched_skills: ["PHP", "MySQL", "React"],
      missing_skills: ["Docker"],
      matched_keywords: ["api", "typescript"],
      experience_fit: "Strong experience match",
      achievements_count: 2,
      resume_included: true,
      resume_text_extracted: true,
      summary: "3 of 4 target skills matched; resume parsed; 2 achievements included.",
      computed_at: "2026-12-08T12:00:00Z",
    };

    render(<MatchScoreBreakdown score={78} details={details} />);
    expect(screen.getByText(/78% · Strong Match/i)).toBeInTheDocument();
    expect(screen.getByText(/Matched Skills \(3\)/i)).toBeInTheDocument();
    expect(screen.getByText(/Missing \/ Unlisted Skills \(1\)/i)).toBeInTheDocument();
    expect(screen.getByText("PHP")).toBeInTheDocument();
    expect(screen.getByText("Docker")).toBeInTheDocument();
    expect(screen.getAllByText(/2 achievements/i).length).toBeGreaterThanOrEqual(1);
  });
});
