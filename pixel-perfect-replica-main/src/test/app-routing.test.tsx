import { QueryClient } from "@tanstack/react-query";
import { createRouter, rootRouteId } from "@tanstack/react-router";
import { describe, expect, it } from "vitest";

import { routeTree } from "@/routeTree.gen";

// Match routes without running loaders or rendering: loaders may need a server or
// network the test run lacks, and jsdom never loads the stylesheets React waits on.
describe("App routing", () => {
  it("matches a page for / instead of falling back to not found", () => {
    const router = createRouter({ routeTree, context: { queryClient: new QueryClient() } });

    const matches = router.matchRoutes("/");

    expect(matches.at(-1)?.routeId).not.toBe(rootRouteId);
  });

  it("matches /jobs and /jobs/$id routes", () => {
    const router = createRouter({ routeTree, context: { queryClient: new QueryClient() } });

    expect(router.matchRoutes("/jobs").at(-1)?.routeId).toBe("/jobs/");
    expect(router.matchRoutes("/jobs/123").at(-1)?.routeId).toBe("/jobs/$id");
  });

  it("matches auth and role dashboard routes", () => {
    const router = createRouter({ routeTree, context: { queryClient: new QueryClient() } });

    expect(router.matchRoutes("/login").at(-1)?.routeId).toBe("/login");
    expect(router.matchRoutes("/register/student").at(-1)?.routeId).toBe("/register/student");
    expect(router.matchRoutes("/register/employer").at(-1)?.routeId).toBe("/register/employer");
    expect(router.matchRoutes("/forgot-password").at(-1)?.routeId).toBe("/forgot-password");
    expect(router.matchRoutes("/reset-password").at(-1)?.routeId).toBe("/reset-password");
    expect(router.matchRoutes("/student/dashboard").at(-1)?.routeId).toBe("/student/dashboard");
    expect(router.matchRoutes("/student/profile").at(-1)?.routeId).toBe("/student/profile");
    expect(router.matchRoutes("/student/resumes").at(-1)?.routeId).toBe("/student/resumes");
    expect(router.matchRoutes("/student/saved-jobs").at(-1)?.routeId).toBe("/student/saved-jobs");
    expect(router.matchRoutes("/student/applications").at(-1)?.routeId).toBe(
      "/student/applications/",
    );
    expect(router.matchRoutes("/student/applications/10").at(-1)?.routeId).toBe(
      "/student/applications/$id",
    );
    expect(router.matchRoutes("/employer/dashboard").at(-1)?.routeId).toBe("/employer/dashboard");
    expect(router.matchRoutes("/employer/profile").at(-1)?.routeId).toBe("/employer/profile");
    expect(router.matchRoutes("/employer/jobs").at(-1)?.routeId).toBe("/employer/jobs/");
    expect(router.matchRoutes("/employer/jobs/new").at(-1)?.routeId).toBe("/employer/jobs/new");
    expect(router.matchRoutes("/employer/jobs/15").at(-1)?.routeId).toBe("/employer/jobs/$id");
    expect(router.matchRoutes("/admin/dashboard").at(-1)?.routeId).toBe("/admin/dashboard");
    expect(router.matchRoutes("/admin/jobs").at(-1)?.routeId).toBe("/admin/jobs/");
  });
});
