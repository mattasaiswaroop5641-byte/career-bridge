import { describe, expect, it } from "vitest";
import { evaluateRouteAccess } from "@/components/careerbridge/protected-route";
import {
  clearCsrfTokenInMemory,
  getCsrfTokenInMemory,
  setCsrfTokenInMemory,
} from "@/services/api-client";
import { getDashboardPathForRole } from "@/services/auth-api";

describe("Phase B Authentication & Role Authorization Helpers", () => {
  it("maps each role to its dedicated dashboard route", () => {
    expect(getDashboardPathForRole("student")).toBe("/student/dashboard");
    expect(getDashboardPathForRole("employer")).toBe("/employer/dashboard");
    expect(getDashboardPathForRole("admin")).toBe("/admin/dashboard");
  });

  it("enforces protected route role restrictions", () => {
    expect(evaluateRouteAccess(null, ["student"])).toBe("unauthenticated");
    expect(evaluateRouteAccess("student", ["employer"])).toBe("forbidden");
    expect(evaluateRouteAccess("employer", ["admin"])).toBe("forbidden");
    expect(evaluateRouteAccess("student", ["student"])).toBe("allowed");
    expect(evaluateRouteAccess("admin", ["admin"])).toBe("allowed");
  });

  it("stores and clears CSRF tokens only in memory (never localStorage)", () => {
    clearCsrfTokenInMemory();
    expect(getCsrfTokenInMemory()).toBeNull();

    setCsrfTokenInMemory("abc123token");
    expect(getCsrfTokenInMemory()).toBe("abc123token");
    expect(window.localStorage.length).toBe(0);

    clearCsrfTokenInMemory();
    expect(getCsrfTokenInMemory()).toBeNull();
  });
});
