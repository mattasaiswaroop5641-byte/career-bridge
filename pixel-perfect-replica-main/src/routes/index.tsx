import { Link, createFileRoute } from "@tanstack/react-router";
import { useEffect, useRef, useState, type CSSProperties } from "react";
import { useQuery } from "@tanstack/react-query";
import {
  ArrowRight,
  BarChart3,
  BookOpen,
  BriefcaseBusiness,
  Check,
  ChevronRight,
  Cloud,
  CodeXml,
  GraduationCap,
  Handshake,
  Headphones,
  HeartPulse,
  Landmark,
  Menu,
  MapPin,
  Palette,
  Scale,
  Search,
  SearchX,
  Shield,
  ShieldCheck,
  TrendingUp,
  Truck,
  UserPlus,
  Users,
  WifiOff,
  Wrench,
  X,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Brand } from "@/components/careerbridge/brand";
import { ThemeToggle } from "@/components/careerbridge/theme-toggle";
import { JobCard } from "@/components/careerbridge/job-card";
import { AnimatedCounter, useRevealOnScroll } from "@/components/careerbridge/motion";
import { useAuth } from "@/context/auth-context";
import { getDashboardPathForRole } from "@/services/auth-api";
import { apiErrorMessage, publicApi } from "@/services/public-api";
import { statisticsApi } from "@/services/statistics-api";
import type { Job, JobSearch } from "@/types/careerbridge";
import heroBanner from "@/assets/hero-job-search.jpg";

export const Route = createFileRoute("/")({
  head: () => ({
    meta: [
      { title: "CareerBridge | Connecting Talent with Opportunity" },
      {
        name: "description",
        content:
          "Find your next career opportunity. Explore jobs, discover career paths, and connect with employers on CareerBridge.",
      },
      { property: "og:title", content: "CareerBridge | Your next chapter starts here" },
      {
        property: "og:description",
        content:
          "Connecting talent with opportunity. Discover jobs and career paths with CareerBridge.",
      },
      { property: "og:type", content: "website" },
      { name: "twitter:card", content: "summary_large_image" },
    ],
  }),
  component: Index,
});
const CATEGORY_VISUALS: Record<string, { icon: typeof BriefcaseBusiness; tone: string }> = {
  "software-development": { icon: CodeXml, tone: "blue" },
  "data-ai": { icon: BarChart3, tone: "amber" },
  "cloud-devops": { icon: Cloud, tone: "blue" },
  cybersecurity: { icon: Shield, tone: "rose" },
  "ui-ux-product": { icon: Palette, tone: "rose" },
  "business-finance": { icon: Landmark, tone: "green" },
  "marketing-growth": { icon: TrendingUp, tone: "amber" },
  "internships-entry-level": { icon: GraduationCap, tone: "blue" },
  "healthcare-life-sciences": { icon: HeartPulse, tone: "rose" },
  "education-training": { icon: BookOpen, tone: "blue" },
  "human-resources-talent": { icon: Users, tone: "green" },
  "sales-business-development": { icon: Handshake, tone: "amber" },
  "engineering-manufacturing": { icon: Wrench, tone: "blue" },
  "operations-supply-chain": { icon: Truck, tone: "green" },
  "customer-support-success": { icon: Headphones, tone: "rose" },
  "legal-compliance": { icon: Scale, tone: "amber" },
};

const topics = [
  { name: "Software Development", slug: "software-development", icon: CodeXml, tone: "blue" },
  { name: "Data & AI", slug: "data-ai", icon: BarChart3, tone: "amber" },
  { name: "Cloud & DevOps", slug: "cloud-devops", icon: Cloud, tone: "blue" },
  { name: "Cybersecurity", slug: "cybersecurity", icon: Shield, tone: "rose" },
  { name: "UI/UX & Product", slug: "ui-ux-product", icon: Palette, tone: "rose" },
  { name: "Business & Finance", slug: "business-finance", icon: Landmark, tone: "green" },
  { name: "Marketing & Growth", slug: "marketing-growth", icon: TrendingUp, tone: "amber" },
  { name: "Internships & Entry Level", slug: "internships-entry-level", icon: GraduationCap, tone: "blue" },
  { name: "Healthcare & Life Sciences", slug: "healthcare-life-sciences", icon: HeartPulse, tone: "rose" },
  { name: "Education & Training", slug: "education-training", icon: BookOpen, tone: "blue" },
  { name: "Human Resources & Talent", slug: "human-resources-talent", icon: Users, tone: "green" },
  { name: "Sales & Business Development", slug: "sales-business-development", icon: Handshake, tone: "amber" },
  { name: "Engineering & Manufacturing", slug: "engineering-manufacturing", icon: Wrench, tone: "blue" },
  { name: "Operations & Supply Chain", slug: "operations-supply-chain", icon: Truck, tone: "green" },
  { name: "Customer Support & Success", slug: "customer-support-success", icon: Headphones, tone: "rose" },
  { name: "Legal & Compliance", slug: "legal-compliance", icon: Scale, tone: "amber" },
];
function Index() {
  const { user, logout } = useAuth();
  const [ready, setReady] = useState(false);
  const [menu, setMenu] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [keyword, setKeyword] = useState("");
  const [location, setLocation] = useState("");
  const [search, setSearch] = useState<JobSearch | null>(null);
  const results = useRef<HTMLElement>(null);
  const categoriesRef = useRef<HTMLElement>(null);
  const howRef = useRef<HTMLElement>(null);
  const employerCtaRef = useRef<HTMLElement>(null);
  const categoriesVisible = useRevealOnScroll(categoriesRef);
  const howVisible = useRevealOnScroll(howRef);
  const employerCtaVisible = useRevealOnScroll(employerCtaRef);
  useEffect(() => {
    setReady(true);
  }, []);
  const jobs = useQuery<Job[]>({
    queryKey: ["home-jobs", search],
    queryFn: async () => (search ? (await publicApi.search(search)).items : publicApi.featured()),
    enabled: ready,
    retry: false,
  });
  const categories = useQuery({
    queryKey: ["home-categories"],
    queryFn: publicApi.categories,
    enabled: ready,
    retry: false,
  });
  const stats = useQuery({
    queryKey: ["home-statistics"],
    queryFn: statisticsApi.get,
    enabled: ready,
    retry: false,
  });
  const listings = jobs.data ?? [];
  const scrollTo = (id: string) => {
    document.getElementById(id)?.scrollIntoView({
      behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches
        ? "instant"
        : "smooth",
    });
    setMenu(false);
  };
  const findJobs = (params: JobSearch) => {
    setSearch(params);
    results.current?.scrollIntoView({ behavior: "smooth" });
  };
  const coming = (name: string) => {
    setNotice(name);
    setMenu(false);
  };
  return (
    <>
      <header className="site-header">
        <div className="page-width header-inner">
          <a href="/" aria-label="CareerBridge home">
            <Brand />
          </a>
          <nav className="desktop-nav" aria-label="Main navigation">
            <Button
              variant="ghost"
              className="nav-current"
              onClick={() => window.scrollTo({ top: 0, behavior: "smooth" })}
            >
              Home
            </Button>
            <Button variant="ghost" onClick={() => scrollTo("featured-jobs")}>
              Find Jobs
            </Button>
            <Button variant="ghost" onClick={() => scrollTo("categories")}>
              Categories
            </Button>
            <Button variant="ghost" onClick={() => scrollTo("how-it-works")}>
              How It Works
            </Button>
          </nav>
          <div className="header-actions">
            <ThemeToggle />
            {user ? (
              <>
                <Button asChild variant="ghost">
                  <Link to={getDashboardPathForRole(user.role)}>Dashboard</Link>
                </Button>
                <Button variant="outline" onClick={() => void logout()}>
                  Sign out
                </Button>
              </>
            ) : (
              <>
                <Button asChild variant="ghost">
                  <Link to="/login">Sign in</Link>
                </Button>
                <Button asChild>
                  <Link to="/register/student">
                    Get Started <ArrowRight />
                  </Link>
                </Button>
              </>
            )}
          </div>
          <Button
            variant="ghost"
            size="icon"
            className="mobile-toggle"
            aria-label={menu ? "Close navigation" : "Open navigation"}
            onClick={() => setMenu(!menu)}
          >
            {menu ? <X /> : <Menu />}
          </Button>
        </div>
        {menu && (
          <nav className="mobile-nav" aria-label="Mobile navigation">
            {[
              ["Find Jobs", "featured-jobs"],
              ["Categories", "categories"],
              ["How It Works", "how-it-works"],
            ].map(([label, id]) => (
              <Button
                key={label}
                variant="ghost"
                onClick={() => {
                  if (id) scrollTo(id);
                }}
              >
                {label}
              </Button>
            ))}
            {user ? (
              <>
                <Button asChild variant="ghost" onClick={() => setMenu(false)}>
                  <Link to={getDashboardPathForRole(user.role)}>Dashboard</Link>
                </Button>
                <Button
                  variant="outline"
                  onClick={() => {
                    setMenu(false);
                    void logout();
                  }}
                >
                  Sign out
                </Button>
              </>
            ) : (
              <>
                <Button asChild variant="ghost" onClick={() => setMenu(false)}>
                  <Link to="/login">Sign in</Link>
                </Button>
                <Button asChild onClick={() => setMenu(false)}>
                  <Link to="/register/student">
                    Get Started <ArrowRight />
                  </Link>
                </Button>
              </>
            )}
            <div className="pt-1">
              <ThemeToggle />
            </div>
          </nav>
        )}
      </header>
      <main>
        <section className="home-hero">
          <img
            className="hero-image"
            src={heroBanner}
            alt="Person searching and applying for jobs on a laptop"
            fetchPriority="high"
          />
          <div className="hero-wash" />
          <div className="page-width hero-inner">
            <div className="hero-copy">
              <span className="eyebrow hero-stagger-1">
                <span className="eyebrow-line" /> YOUR FUTURE STARTS HERE
              </span>
              <h1 className="hero-stagger-2">
                CareerBridge
                <br />
                <span>
                  Your next chapter.
                  <br />
                  Your next opportunity.
                </span>
              </h1>
              <p className="hero-stagger-3">
                Connecting Talent with Opportunity.
                <br />
                Find a role where your skills meet your ambitions.
              </p>
              <form
                className="search-bar hero-stagger-4"
                onSubmit={(event) => {
                  event.preventDefault();
                  findJobs({ keyword: keyword.trim(), location: location.trim() });
                }}
              >
                <label>
                  <Search size={19} />
                  <span className="sr-only">Job title, keyword, or company</span>
                  <input
                    value={keyword}
                    onChange={(e) => setKeyword(e.target.value)}
                    placeholder="Job title, keyword, or company"
                  />
                </label>
                <label className="location-field">
                  <MapPin size={19} />
                  <span className="sr-only">City or remote</span>
                  <input
                    value={location}
                    onChange={(e) => setLocation(e.target.value)}
                    placeholder="City or remote"
                  />
                </label>
                <Button type="submit" className="search-submit">
                  <Search />
                  Search Jobs
                </Button>
              </form>
              <div className="popular-searches hero-stagger-5">
                <span>Popular searches:</span>
                {["Software Developer", "UI/UX Designer", "Internships"].map((term) => (
                  <Button
                    variant="link"
                    key={term}
                    onClick={() => {
                      setKeyword(term);
                      findJobs({ keyword: term });
                    }}
                  >
                    {term}
                  </Button>
                ))}
              </div>
              <div className="hero-assurance hero-stagger-5">
                <ShieldCheck size={17} />
                <span>Real opportunities. Meaningful connections.</span>
              </div>
            </div>
          </div>
        </section>
        <section
          className="statistics-band"
          aria-label="Platform statistics"
          aria-busy={!ready || stats.isFetching}
        >
          <div className="page-width stats-inner">
            {[
              { label: "Job opportunities", icon: BriefcaseBusiness, value: stats.data?.jobs },
              { label: "Employers", icon: Landmark, value: stats.data?.employers },
              { label: "Job seekers", icon: Users, value: stats.data?.job_seekers },
              { label: "Career categories", icon: GraduationCap, value: stats.data?.categories },
            ].map((item) => (
              <div className="stat-item" key={item.label}>
                <item.icon size={25} />
                <div>
                  <strong>
                    {!ready || stats.isFetching ? (
                      "…"
                    ) : stats.isError || item.value === undefined ? (
                      "—"
                    ) : (
                      <AnimatedCounter value={item.value} />
                    )}
                  </strong>
                  <span>{item.label}</span>
                </div>
              </div>
            ))}
          </div>
          <p className="stats-note" role="status" aria-live="polite">
            {!ready || stats.isFetching
              ? "Loading platform statistics…"
              : stats.isError
                ? "Platform statistics couldn’t be loaded. Please try again later."
                : !stats.data
                  ? "No platform statistics are available yet."
                  : ""}
          </p>
        </section>
        <section
          ref={categoriesRef}
          className={`page-width content-section cb-reveal${categoriesVisible ? " is-visible" : ""}`}
          id="categories"
        >
          <div className="section-heading">
            <div>
              <span className="section-eyebrow">EXPLORE THE POSSIBILITIES</span>
              <h2>Find your field. Build your future.</h2>
              <p>Discover opportunities in the areas that inspire you.</p>
            </div>
            <Button variant="link" onClick={() => scrollTo("featured-jobs")}>
              Explore jobs <ArrowRight />
            </Button>
          </div>
          <div className="category-grid">
            {(categories.data?.length
              ? categories.data.map((cat, i) => {
                  const visual =
                    (cat.slug ? CATEGORY_VISUALS[cat.slug] : undefined) ??
                    topics[i % topics.length];
                  return {
                    ...cat,
                    icon: visual?.icon || BriefcaseBusiness,
                    tone: visual?.tone || "blue",
                  };
                })
              : topics
            ).map((cat, idx) => (
              <Button
                variant="outline"
                className={`category-card${categoriesVisible ? " cb-stagger-item" : ""}`}
                style={{ "--stagger-index": Math.min(idx, 15) } as CSSProperties}
                key={cat.name}
                onClick={() => findJobs({ category: cat.name })}
              >
                <span className={`category-icon tone-${cat.tone}`}>
                  <cat.icon size={23} />
                </span>
                <span className="category-label">
                  {cat.name}
                  {"job_count" in cat && typeof cat.job_count === "number" && (
                    <small>{cat.job_count} opportunities</small>
                  )}
                </span>
                <ChevronRight size={17} />
              </Button>
            ))}
          </div>
        </section>
        <section className="featured-band" ref={results} id="featured-jobs">
          <div className="page-width content-section">
            <div className="section-heading">
              <div>
                <span className="section-eyebrow">TAKE THE NEXT STEP</span>
                <h2>{search ? "Your job search" : "Featured opportunities"}</h2>
                <p>
                  {search
                    ? [search.keyword, search.location, search.category]
                        .filter(Boolean)
                        .join(" · ") || "All opportunities"
                    : "A new role could be the beginning of something great."}
                </p>
              </div>
              <Button asChild variant="link">
                <Link to="/jobs">
                  View all jobs <ArrowRight />
                </Link>
              </Button>
            </div>
            {jobs.isFetching || !ready ? (
              <div className="job-grid" aria-label="Loading opportunities">
                {[1, 2, 3].map((n) => (
                  <div className="job-skeleton" key={n}>
                    <span />
                    <span />
                    <span />
                  </div>
                ))}
              </div>
            ) : jobs.isError ? (
              <div className="jobs-state" role="status">
                <span className="state-icon">
                  <WifiOff size={26} />
                </span>
                <h3>Opportunities are just a connection away</h3>
                <p>{apiErrorMessage(jobs.error)}</p>
                <Button variant="outline" onClick={() => void jobs.refetch()}>
                  Try again <ArrowRight />
                </Button>
              </div>
            ) : listings.length ? (
              <div
                className="job-grid cb-animate-in"
                key={search ? JSON.stringify(search) : "featured"}
              >
                {listings.map((job, idx) => (
                  <JobCard key={job.id} job={job} index={idx} />
                ))}
              </div>
            ) : (
              <div className="jobs-state" role="status">
                <span className="state-icon">
                  <SearchX size={27} />
                </span>
                <h3>
                  {search ? "No matching opportunities yet" : "New opportunities are on their way"}
                </h3>
                <p>
                  {search
                    ? "Try another keyword or a different location."
                    : "Check back soon for featured jobs from our employers."}
                </p>
                {search && (
                  <Button
                    variant="outline"
                    onClick={() => {
                      setSearch(null);
                      setKeyword("");
                      setLocation("");
                    }}
                  >
                    Clear search <X />
                  </Button>
                )}
              </div>
            )}
            <div className="source-note">
              <ShieldCheck size={14} />
              Job sources are clearly identified. External listings link to their original
              application page.
            </div>
          </div>
        </section>
        <section
          ref={howRef}
          className={`page-width content-section how-section cb-reveal${howVisible ? " is-visible" : ""}`}
          id="how-it-works"
        >
          <div className="center-heading">
            <span className="section-eyebrow">A SIMPLE PATH FORWARD</span>
            <h2>Your next opportunity, in three steps.</h2>
            <p>Less searching. More moving forward.</p>
          </div>
          <div className="steps-grid">
            {[
              {
                icon: UserPlus,
                title: "Create your profile",
                text: "Tell your story. Add your skills, experience, and resume to put your best foot forward.",
              },
              {
                icon: Search,
                title: "Discover the right role",
                text: "Explore opportunities that match your interests, skills, and the way you want to work.",
              },
              {
                icon: BriefcaseBusiness,
                title: "Make your next move",
                text: "Apply for roles, connect with employers, and take the next step in your career.",
              },
            ].map((step, i) => (
              <div
                className={`step${howVisible ? " cb-stagger-item" : ""}`}
                style={{ "--stagger-index": i } as CSSProperties}
                key={step.title}
              >
                <div className="step-icon">
                  <step.icon size={26} />
                  <span>{String(i + 1).padStart(2, "0")}</span>
                </div>
                <h3>{step.title}</h3>
                <p>{step.text}</p>
              </div>
            ))}
          </div>
        </section>
        <section
          ref={employerCtaRef}
          className={`employer-band cb-reveal${employerCtaVisible ? " is-visible" : ""}`}
        >
          <div className="page-width employer-inner">
            <div>
              <span className="employer-eyebrow">FOR EMPLOYERS</span>
              <h2>Great teams start with great talent.</h2>
              <p>
                Connect with people who bring the skills, passion, and potential
                <br className="desktop-break" /> your team needs to move forward.
              </p>
              <div className="employer-benefits">
                <span>
                  <Check size={16} />
                  Reach the right candidates
                </span>
                <span>
                  <Check size={16} />
                  Build your next great team
                </span>
              </div>
            </div>
            <Button asChild variant="recruit" size="lg">
              <Link to={user ? getDashboardPathForRole(user.role) : "/register/employer"}>
                Start Hiring <ArrowRight />
              </Link>
            </Button>
          </div>
        </section>
      </main>
      <footer className="site-footer">
        <div className="page-width footer-main">
          <div className="footer-brand">
            <Brand />
            <p>Connecting Talent with Opportunity.</p>
            <p>
              A bridge between where you are
              <br />
              and where you want to be.
            </p>
          </div>
          <div>
            <h3>For Job Seekers</h3>
            <Button variant="link" onClick={() => scrollTo("featured-jobs")}>
              Find Jobs
            </Button>
            <Button variant="link" onClick={() => scrollTo("categories")}>
              Explore Categories
            </Button>
            <Button asChild variant="link">
              <Link to="/register/student">Create an Account</Link>
            </Button>
          </div>
          <div>
            <h3>For Employers</h3>
            <Button asChild variant="link">
              <Link to="/register/employer">Post a Job</Link>
            </Button>
            <Button asChild variant="link">
              <Link to="/login">Employer Sign In</Link>
            </Button>
          </div>
          <div>
            <h3>CareerBridge</h3>
            <Button variant="link" onClick={() => scrollTo("how-it-works")}>
              How It Works
            </Button>
            <Button variant="link" onClick={() => coming("Privacy policy")}>
              Privacy Policy
            </Button>
            <Button variant="link" onClick={() => coming("Terms of service")}>
              Terms of Service
            </Button>
          </div>
        </div>
        <div className="page-width footer-bottom">
          <span>© 2026 CareerBridge. All rights reserved.</span>
          <span>
            Built for brighter futures. <ArrowUpIcon />
          </span>
        </div>
      </footer>
      <Dialog
        open={notice !== null}
        onOpenChange={(open) => {
          if (!open) setNotice(null);
        }}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{notice}</DialogTitle>
            <DialogDescription>
              This page is not available yet. CareerBridge is being built in phases; account access
              and employer tools will follow the homepage.
            </DialogDescription>
          </DialogHeader>
          <Button onClick={() => setNotice(null)}>
            Back to CareerBridge <ArrowRight />
          </Button>
        </DialogContent>
      </Dialog>
    </>
  );
}
function ArrowUpIcon() {
  return <ArrowRight size={13} />;
}
