import { Link, useNavigate } from "@tanstack/react-router";
import { BriefcaseBusiness, Building2, LayoutDashboard, LogOut, PlusCircle } from "lucide-react";
import { Brand } from "@/components/careerbridge/brand";
import { ThemeToggle } from "@/components/careerbridge/theme-toggle";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/context/auth-context";

type EmployerTab = "dashboard" | "jobs" | "new-job" | "profile";

export function EmployerNav({ active }: { active: EmployerTab }) {
  const { logout } = useAuth();
  const navigate = useNavigate();

  const handleLogout = async () => {
    await logout();
    await navigate({ to: "/login", replace: true });
  };

  const tabs: Array<{ key: EmployerTab; to: string; label: string; icon: typeof LayoutDashboard }> = [
    { key: "dashboard", to: "/employer/dashboard", label: "Dashboard", icon: LayoutDashboard },
    { key: "jobs", to: "/employer/jobs", label: "My Jobs", icon: BriefcaseBusiness },
    { key: "new-job", to: "/employer/jobs/new", label: "Post a Job", icon: PlusCircle },
    { key: "profile", to: "/employer/profile", label: "Company Profile", icon: Building2 },
  ];

  return (
    <header className="site-header">
      <div className="page-width header-inner">
        <Link to="/" aria-label="CareerBridge home">
          <Brand />
        </Link>
        <nav className="desktop-nav" aria-label="Employer navigation">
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
            <Link to="/jobs">Public Job Board</Link>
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
