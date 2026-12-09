import { Link, useNavigate } from "@tanstack/react-router";
import { Loader2, ShieldAlert } from "lucide-react";
import { useEffect, type ReactNode } from "react";
import { Brand } from "@/components/careerbridge/brand";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";
import { getDashboardPathForRole } from "@/services/auth-api";
import type { UserRole } from "@/types/careerbridge";

interface ProtectedRouteProps {
  allowedRoles?: UserRole[] | undefined;
  children: ReactNode;
}

export function evaluateRouteAccess(
  userRole: UserRole | null,
  allowedRoles?: UserRole[],
): "unauthenticated" | "forbidden" | "allowed" {
  if (!userRole) return "unauthenticated";
  if (allowedRoles && allowedRoles.length > 0 && !allowedRoles.includes(userRole)) {
    return "forbidden";
  }
  return "allowed";
}

export function ProtectedRoute({ allowedRoles, children }: ProtectedRouteProps) {
  const { user, isLoading } = useAuth();
  const navigate = useNavigate();

  const status = evaluateRouteAccess(user?.role ?? null, allowedRoles);

  useEffect(() => {
    if (!isLoading && status === "unauthenticated") {
      void navigate({ to: "/login", replace: true });
    }
  }, [isLoading, status, navigate]);

  if (isLoading) {
    return (
      <div className="min-h-screen flex flex-col items-center justify-center bg-background px-4 gap-3">
        <Brand />
        <div className="flex items-center gap-2 text-sm text-muted-foreground">
          <Loader2 size={18} className="animate-spin" />
          <span>Restoring your session…</span>
        </div>
      </div>
    );
  }

  if (status === "unauthenticated") {
    return (
      <div className="min-h-screen flex items-center justify-center bg-background px-4">
        <div className="job-card max-w-md w-full p-6 text-center space-y-4">
          <h1 className="text-xl font-bold">Authentication Required</h1>
          <p className="text-sm text-muted-foreground">
            Please sign in with your CareerBridge account to continue.
          </p>
          <Button asChild className="w-full">
            <Link to="/login">Go to Sign In</Link>
          </Button>
        </div>
      </div>
    );
  }

  if (status === "forbidden" && user) {
    const homeDashboard = getDashboardPathForRole(user.role);
    return (
      <div className="min-h-screen flex items-center justify-center bg-background px-4">
        <div className="job-card max-w-md w-full p-6 text-center space-y-4">
          <span className="state-icon mx-auto">
            <ShieldAlert size={24} />
          </span>
          <h1 className="text-xl font-bold">Access Restricted</h1>
          <p className="text-sm text-muted-foreground">
            Your account role (<strong>{user.role}</strong>) does not have permission to view this
            area.
          </p>
          <div className="flex flex-col gap-2">
            <Button asChild>
              <Link to={homeDashboard}>Go to My Dashboard</Link>
            </Button>
            <Button asChild variant="outline">
              <Link to="/">Back to Homepage</Link>
            </Button>
          </div>
        </div>
      </div>
    );
  }

  return <>{children}</>;
}
