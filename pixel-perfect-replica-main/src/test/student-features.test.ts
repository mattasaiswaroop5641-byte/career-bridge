import { describe, expect, it } from "vitest";
import {
  studentEndpoints,
  validateResumeClientFile,
} from "@/services/student-api";

describe("Phase D Student Features & Resume Client Validation", () => {
  it("defines expected student endpoints", () => {
    expect(studentEndpoints.dashboard).toBe("/student/dashboard");
    expect(studentEndpoints.profile).toBe("/student/profile");
    expect(studentEndpoints.uploadResume).toBe("/student/resume");
    expect(studentEndpoints.resumes).toBe("/student/resumes");
    expect(studentEndpoints.scoreResume(9)).toBe("/student/resume/9/score");
    expect(studentEndpoints.applyJob(15)).toBe("/jobs/15/apply");
    expect(studentEndpoints.saveJob(15)).toBe("/jobs/15/save");
  });

  it("accepts valid PDF and DOCX files under 20 MB and rejects > 20 MB", () => {
    const pdf = new File(["%PDF-1.4"], "resume.pdf", { type: "application/pdf" });
    const docx = new File(["PK\x03\x04"], "cv.docx", {
      type: "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
    });
    const tenMb = new File([new Uint8Array(10 * 1024 * 1024)], "large_resume.pdf", {
      type: "application/pdf",
    });
    const twentyOneMb = new File([new Uint8Array(21 * 1024 * 1024)], "too_big.pdf", {
      type: "application/pdf",
    });

    expect(validateResumeClientFile(pdf)).toBeNull();
    expect(validateResumeClientFile(docx)).toBeNull();
    expect(validateResumeClientFile(tenMb)).toBeNull();
    expect(validateResumeClientFile(twentyOneMb)).toMatch(/20 MB/i);
  });

  it("rejects executable, invalid extension, and empty files", () => {
    const exe = new File(["MZ"], "malware.exe", { type: "application/octet-stream" });
    const php = new File(["<?php"], "shell.php", { type: "application/x-php" });
    const empty = new File([], "empty.pdf", { type: "application/pdf" });

    expect(validateResumeClientFile(exe)).not.toBeNull();
    expect(validateResumeClientFile(php)).not.toBeNull();
    expect(validateResumeClientFile(empty)).not.toBeNull();
    expect(validateResumeClientFile(null)).not.toBeNull();
  });
});
