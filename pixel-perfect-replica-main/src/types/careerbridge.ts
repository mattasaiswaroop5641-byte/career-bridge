export interface ApiResponse<T> {
  success: boolean;
  message: string;
  data: T;
  errors?: Record<string, string[]> | undefined;
}

export type UserRole = "student" | "employer" | "admin";

export interface StudentProfile {
  id: number;
  headline: string | null;
  phone: string | null;
  location: string | null;
  bio: string | null;
  education: unknown;
  experience_years: number;
  skills: string[] | null;
  preferred_job_types: string[] | null;
  portfolio_url: string | null;
  linkedin_url: string | null;
  github_url: string | null;
  created_at: string;
  updated_at: string;
}

export interface EmployerProfile {
  id: number;
  company_name: string;
  company_slug: string;
  industry: string | null;
  company_size: string | null;
  website_url: string | null;
  location: string | null;
  description: string | null;
  logo_path: string | null;
  is_verified: boolean;
  created_at: string;
  updated_at: string;
}

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  role: UserRole;
  is_active: boolean;
  email_verified_at: string | null;
  last_login_at: string | null;
  created_at: string;
  profile: StudentProfile | EmployerProfile | null;
}

export interface RegisterStudentPayload {
  name: string;
  email: string;
  role: "student";
  password: string;
  password_confirmation: string;
  headline?: string | undefined;
  location?: string | undefined;
}

export interface RegisterEmployerPayload {
  name: string;
  email: string;
  role: "employer";
  password: string;
  password_confirmation: string;
  company_name: string;
  industry?: string | undefined;
  location?: string | undefined;
  website_url?: string | undefined;
}

export type RegisterPayload = RegisterStudentPayload | RegisterEmployerPayload;

export interface LoginPayload {
  email: string;
  password: string;
}

export interface ResetPasswordPayload {
  token: string;
  password: string;
  password_confirmation: string;
}

export type JobSource = "Jooble" | "Adzuna" | "employer" | "jooble" | "adzuna";

export interface Job {
  id: string | number;
  title: string;
  company: string;
  company_name?: string | undefined;
  location: string;
  job_type: string;
  salary?: string | undefined;
  salary_min?: number | null | undefined;
  salary_max?: number | null | undefined;
  currency?: string | null | undefined;
  source: JobSource;
  external_id?: string | null | undefined;
  category?: string | undefined;
  category_slug?: string | null | undefined;
  description?: string | undefined;
  experience_level?: string | null | undefined;
  skills?: string[] | undefined;
  requirements?: string[] | undefined;
  benefits?: string[] | undefined;
  external_url?: string | undefined;
  apply_url?: string | null | undefined;
  is_featured?: boolean | undefined;
  moderation_status?: string | undefined;
  availability_status?: string | undefined;
  provider_posted_at?: string | null | undefined;
  last_checked_at?: string | null | undefined;
  created_at?: string | undefined;
}

export interface Category {
  id: string | number;
  name: string;
  slug?: string | undefined;
  description?: string | null | undefined;
  job_count?: number | undefined;
}

export interface PlatformStats {
  jobs: number;
  employers: number;
  job_seekers: number;
  categories: number;
  total_applications?: number | undefined;
}

export interface PaginationMeta {
  current_page: number;
  per_page: number;
  total: number;
  total_pages: number;
}

export interface PaginatedJobs {
  items: Job[];
  pagination: PaginationMeta;
}

export interface JobSearch {
  keyword?: string | undefined;
  location?: string | undefined;
  category?: string | undefined;
  job_type?: string | undefined;
  source?: string | undefined;
  salary_min?: number | undefined;
  salary_max?: number | undefined;
  sort?: "newest" | "oldest" | "salary_desc" | "salary_asc" | undefined;
  page?: number | undefined;
  per_page?: number | undefined;
}

export interface StudentEducationEntry {
  degree: string;
  institution: string;
  field?: string | null | undefined;
  graduation_year?: string | null | undefined;
}

export interface StudentAchievementEntry {
  title: string;
  issuer: string | null;
  year: string | null;
  description: string | null;
  attachment_filename?: string | null | undefined;
  attachment_stored_name?: string | null | undefined;
  attachment_mime?: string | null | undefined;
  attachment_size?: number | null | undefined;
}

export interface ApplicationMatchDetails {
  score: number;
  skills_score: number;
  keywords_score: number;
  experience_achievements_score: number;
  matched_skills: string[];
  missing_skills: string[];
  matched_keywords: string[];
  experience_fit: string;
  achievements_count: number;
  resume_included: boolean;
  resume_text_extracted: boolean;
  summary: string;
  computed_at: string;
}

export interface StudentFullProfile {
  user_id: number;
  name: string;
  email: string;
  headline: string | null;
  phone: string | null;
  location: string | null;
  bio: string | null;
  education: StudentEducationEntry[];
  achievements: StudentAchievementEntry[];
  experience_years: number;
  skills: string[];
  preferred_job_types: string[];
  portfolio_url: string | null;
  linkedin_url: string | null;
  github_url: string | null;
}

export interface StudentProfileUpdatePayload {
  name: string;
  headline?: string | undefined;
  phone?: string | undefined;
  location?: string | undefined;
  bio?: string | undefined;
  experience_years: number;
  skills: string[];
  preferred_job_types: string[];
  education: StudentEducationEntry[];
  achievements?: StudentAchievementEntry[] | undefined;
  portfolio_url?: string | undefined;
  linkedin_url?: string | undefined;
  github_url?: string | undefined;
}

export interface ResumeItem {
  id: number;
  original_filename: string;
  mime_type: string;
  file_size: number;
  is_primary: boolean;
  created_at: string;
  updated_at: string;
}

export type ApplicationStatus =
  | "submitted"
  | "reviewed"
  | "shortlisted"
  | "rejected"
  | "withdrawn";

export interface StudentApplication {
  id: number;
  job_id: number;
  job_title: string;
  company_name: string;
  location: string;
  job_type: string;
  source: string;
  resume_id: number | null;
  resume_filename: string | null;
  cover_letter: string | null;
  match_score: number | null;
  match_details: ApplicationMatchDetails | null;
  status: ApplicationStatus;
  reviewed_at: string | null;
  created_at: string;
  updated_at: string;
  job_description?: string | null | undefined;
}

export interface SavedJobItem {
  saved_id: number;
  saved_at: string;
  id: number;
  title: string;
  company: string;
  company_name: string;
  location: string;
  job_type: string;
  category: string | null;
  source: JobSource;
  apply_url: string | null;
  external_url: string | null;
  availability_status: string;
  is_available: boolean;
}

export interface StudentDashboardData {
  stats: {
    total_applications: number;
    pending_applications: number;
    reviewing_applications: number;
    shortlisted_applications: number;
    rejected_applications: number;
    saved_jobs: number;
    resumes_count: number;
    profile_completion: number;
  };
  profile_completion: {
    percentage: number;
    missing: string[];
  };
  recent_applications: Array<{
    id: number;
    job_id: number;
    job_title: string;
    company_name: string;
    location: string;
    job_type: string;
    status: ApplicationStatus;
    match_score: number | null;
    match_details: ApplicationMatchDetails | null;
    created_at: string;
    reviewed_at: string | null;
  }>;
}

export type ModerationStatus = "pending" | "approved" | "rejected";
export type AvailabilityStatus = "unverified" | "open_confirmed" | "closed" | "expired";

export interface EmployerJobItem {
  id: number;
  employer_id: number;
  source: string;
  title: string;
  company_name: string;
  location: string;
  description: string;
  salary_min: number | null;
  salary_max: number | null;
  currency: string | null;
  job_type: string;
  experience_level: string | null;
  category_id: number | null;
  category: string | null;
  category_slug: string | null;
  skills: string[];
  requirements: string[];
  benefits: string[];
  moderation_status: ModerationStatus;
  availability_status: AvailabilityStatus;
  moderation_notes: string | null;
  moderated_at: string | null;
  applicant_count: number;
  created_at: string;
  updated_at: string;
}

export interface EmployerJobPayload {
  title: string;
  company_name?: string | undefined;
  location: string;
  description: string;
  salary_min?: number | null | undefined;
  salary_max?: number | null | undefined;
  currency?: string | undefined;
  job_type: string;
  experience_level?: string | undefined;
  category_id: number;
  skills: string[];
  requirements: string[];
  benefits: string[];
}

export interface EmployerProfileUpdatePayload {
  name: string;
  company_name: string;
  industry?: string | undefined;
  company_size?: string | undefined;
  website_url?: string | undefined;
  location?: string | undefined;
  description?: string | undefined;
}

export interface EmployerDashboardData {
  profile: EmployerProfile & { name: string; email: string };
  stats: {
    total_jobs: number;
    pending_jobs: number;
    approved_jobs: number;
    rejected_jobs: number;
    closed_jobs: number;
    total_applicants: number;
  };
  recent_jobs: EmployerJobItem[];
}

export interface EmployerApplicantItem {
  id: number;
  job_id: number;
  student_id: number;
  candidate_name: string;
  candidate_email: string;
  headline: string | null;
  location: string | null;
  experience_years: number;
  skills: string[];
  achievements: StudentAchievementEntry[];
  education: StudentEducationEntry[];
  portfolio_url: string | null;
  linkedin_url: string | null;
  github_url: string | null;
  resume_id: number | null;
  resume_filename: string | null;
  resume_size: number | null;
  cover_letter: string | null;
  match_score: number | null;
  match_details: ApplicationMatchDetails | null;
  status: ApplicationStatus;
  employer_notes: string | null;
  reviewed_at: string | null;
  created_at: string;
  updated_at: string;
}

export interface InterviewChatMessage {
  id: number;
  application_id: number;
  sender_user_id: number;
  sender_role: "employer" | "student";
  sender_name: string;
  message: string;
  read_at: string | null;
  created_at: string;
}

export interface InterviewChatThread {
  application_id: number;
  job_id: number;
  job_title: string;
  company_name: string;
  candidate_name: string;
  status: ApplicationStatus;
  can_chat: boolean;
  messages: InterviewChatMessage[];
}

export interface ResumeScorePreview {
  resume_id: number;
  resume_filename: string;
  word_count: number;
  resume_text_extracted: boolean;
  job_id?: number;
  job_title?: string;
  company_name?: string;
  match_score?: number;
  match_details?: ApplicationMatchDetails;
  skills_count?: number;
  achievements_count?: number;
  top_job_matches?: Array<{
    job_id: number;
    job_title: string;
    company_name: string;
    match_score: number;
    match_details: ApplicationMatchDetails;
  }>;
}

export interface AdminJobItem {
  id: number;
  employer_id: number | null;
  employer_email: string | null;
  source: string;
  title: string;
  company_name: string;
  location: string;
  description: string;
  salary_min: number | null;
  salary_max: number | null;
  currency: string | null;
  job_type: string | null;
  experience_level: string | null;
  category_id: number | null;
  category: string | null;
  skills: string[];
  requirements: string[];
  benefits: string[];
  moderation_status: ModerationStatus;
  availability_status: AvailabilityStatus;
  moderated_by: number | null;
  moderator_name: string | null;
  moderated_at: string | null;
  moderation_notes: string | null;
  created_at: string;
  updated_at: string;
}

export interface PaginatedAdminJobs {
  items: AdminJobItem[];
  pagination: PaginationMeta;
}

export interface AdminDashboardData {
  stats: {
    total_jobs: number;
    pending_jobs: number;
    approved_jobs: number;
    rejected_jobs: number;
    total_users: number;
    active_students: number;
    active_employers: number;
    active_admins: number;
    total_applications: number;
    active_categories: number;
  };
  recent_activity: Array<{
    id: number;
    admin_id: number;
    admin_name: string;
    action: string;
    target_type: string;
    target_id: number | null;
    details: Record<string, unknown> | null;
    ip_address: string | null;
    created_at: string;
  }>;
}
