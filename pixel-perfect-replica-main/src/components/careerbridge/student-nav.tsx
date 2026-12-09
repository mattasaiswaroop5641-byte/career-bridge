import { Link, useNavigate } from "@tanstack/react-router";
import {
  Bookmark,
  BriefcaseBusiness,
  FileText,
  LayoutDashboard,
  LogOut,
  UserCheck,
} from "lucide-react";
import { Brand } from "@/components/careerbridge/brand";
import { ThemeToggle } from "@/components/careerbridge/theme-toggle";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";

type StudentTab = "dashboard" | "profile" | "resumes" | "applications" | "saved-jobs";

export function StudentNav({ active }: { active: StudentTab }) {
  const { logout } = useAuth();
  const navigate = useNavigate();

  const handleLogout = async () => {
    await logout();
    await navigate({ to: "/login", replace: true });
  };

  const tabs: Array<{ key: StudentTab; to: string; label: string; icon: typeof LayoutDashboard }> = [
    { key: "dashboard", to: "/student/dashboard", label: "Dashboard", icon: LayoutDashboard },
    { key: "profile", to: "/student/profile", label: "Profile", icon: UserCheck },
    { key: "resumes", to: "/student/resumes", label: "Resumes", icon: FileText },
    { key: "applications", to: "/student/applications", label: "Applications", icon: BriefcaseBusiness },
    { key: "saved-jobs", to: "/student/saved-jobs", label: "Saved Jobs", icon: Bookmark },
  ];

  return (
    <header className="site-header">
      <div className="page-width header-inner">
        <Link to="/" aria-label="CareerBridge home">
          <Brand />
        </Link>
        <nav className="desktop-nav" aria-label="Student navigation">
          {tabs.map((tab) => (
            <Button
              key={tab.key}
              asChild
              variant="ghost"
              className={active === tab.key ? "nav-current" : undefined}
            >
              <Link to={tab.to}>
                <tab.icon size={15} /> {tab.label}
              </Link>
            </Button>
          ))}
        </nav>
        <div className="header-actions">
          <ThemeToggle />
          <Button asChild variant="ghost">
            <Link to="/jobs">Browse Jobs</Link>
          </Button>
          <Button variant="outline" onClick={() => void handleLogout()}>
            <LogOut size={16} /> Sign Out
          </Button>
        </div>
      </div>
      <div className="page-width flex flex-wrap gap-2 pb-3 lg:hidden">
        {tabs.map((tab) => (
          <Button
            key={tab.key}
            asChild
            size="sm"
            variant={active === tab.key ? "default" : "outline"}
          >
            <Link to={tab.to}>{tab.label}</Link>
          </Button>
        ))}
      </div>
    </header>
  );
}
