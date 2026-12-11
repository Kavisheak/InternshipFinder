import { lazy, Suspense } from 'react'
import { Navigate, Route, Routes, useLocation } from 'react-router-dom'
import { homeFor, useAuth } from './context/AuthContext'
import AppShell from './layouts/AppShell'
import { PageLoader } from './components/ui'

const L = (f) => lazy(f)
// public
const Landing = L(() => import('./pages/public/Landing'))
const Login = L(() => import('./pages/public/Login'))
const Register = L(() => import('./pages/public/Register'))
const ForgotPassword = L(() => import('./pages/public/ForgotPassword'))
const ResetPassword = L(() => import('./pages/public/ResetPassword'))
const VerifyEmail = L(() => import('./pages/public/VerifyEmail'))
const Verify = L(() => import('./pages/public/Verify'))
// shared
const Notifications = L(() => import('./pages/shared/Notifications'))
const AccountSettings = L(() => import('./pages/shared/AccountSettings'))
const InternWorkspace = L(() => import('./pages/shared/InternWorkspace'))
const CertificateRegistry = L(() => import('./pages/shared/CertificateRegistry'))
const Messages = L(() => import('./pages/shared/Messages'))
const Announcements = L(() => import('./pages/shared/Announcements'))
const CaseDetail = L(() => import('./pages/shared/CaseDetail'))
const CaseQueue = L(() => import('./pages/shared/CaseQueue'))
const MyCases = L(() => import('./pages/shared/CaseQueue').then((m) => ({ default: m.MyCases })))
const AdminReports = L(() => import('./pages/shared/Reports').then((m) => ({ default: m.AdminReports })))
const CompanyReports = L(() => import('./pages/shared/Reports').then((m) => ({ default: m.CompanyReports })))
const MentorReports = L(() => import('./pages/shared/Reports').then((m) => ({ default: m.MentorReports })))
// mentor
const MentorDashboard = L(() => import('./pages/mentor/Dashboard'))
const MentorInterns = L(() => import('./pages/mentor/Pages').then((m) => ({ default: m.MentorInterns })))
const MentorPlanner = L(() => import('./pages/mentor/Pages').then((m) => ({ default: m.MentorPlanner })))
const MentorReviews = L(() => import('./pages/mentor/Pages').then((m) => ({ default: m.MentorReviews })))
const MentorLeave = L(() => import('./pages/mentor/Pages').then((m) => ({ default: m.MentorLeave })))
const MentorProfile = L(() => import('./pages/mentor/Pages').then((m) => ({ default: m.MentorProfile })))
// student
const StudentDashboard = L(() => import('./pages/student/Dashboard'))
const Browse = L(() => import('./pages/student/Browse'))
const PostingDetail = L(() => import('./pages/student/PostingDetail'))
const Saved = L(() => import('./pages/student/Saved'))
const MyApplications = L(() => import('./pages/student/Applications'))
const MyInterviews = L(() => import('./pages/student/Interviews'))
const MyOffers = L(() => import('./pages/student/Offers'))
const MyInternship = L(() => import('./pages/student/Internship'))
const StudentProfile = L(() => import('./pages/student/Profile'))
// company
const CompanyDashboard = L(() => import('./pages/company/Dashboard'))
const CompanyProfile = L(() => import('./pages/company/Profile'))
const Staff = L(() => import('./pages/company/Staff'))
const Postings = L(() => import('./pages/company/Postings'))
const PostingForm = L(() => import('./pages/company/PostingForm'))
const Applications = L(() => import('./pages/company/Applications'))
const ApplicationDetail = L(() => import('./pages/company/ApplicationDetail'))
const Interviews = L(() => import('./pages/company/Interviews'))
const Offers = L(() => import('./pages/company/Offers'))
const Mentors = L(() => import('./pages/company/Mentors'))
const Interns = L(() => import('./pages/company/Interns'))
const Approvals = L(() => import('./pages/company/Approvals'))
// admin
const AdminDashboard = L(() => import('./pages/admin/Dashboard'))
const Companies = L(() => import('./pages/admin/Companies'))
const Users = L(() => import('./pages/admin/Users'))
const Moderation = L(() => import('./pages/admin/Moderation'))
const AdminInternships = L(() => import('./pages/admin/Internships'))
const Audit = L(() => import('./pages/admin/Audit'))
const SystemSettings = L(() => import('./pages/admin/Settings'))

function NoAccess({ home }) {
  return (
    <div className="flex min-h-screen items-center justify-center bg-slate-50 p-6">
      <div className="max-w-md rounded-2xl bg-white p-8 text-center shadow-sm ring-1 ring-slate-200">
        <p className="text-sm font-semibold text-brand-600">403</p>
        <h1 className="mt-2 text-xl font-semibold text-slate-900">You don't have access to this page</h1>
        <p className="mt-2 text-sm text-slate-500">This area is for a different type of account. If you think this is a mistake, contact the InternFinder team.</p>
        <a href={home} className="mt-6 inline-flex h-10 items-center rounded-lg bg-brand-600 px-4 text-sm font-medium text-white hover:bg-brand-700">Go to my dashboard</a>
      </div>
    </div>
  )
}

function RequireRole({ role }) {
  const { user, loading } = useAuth()
  const location = useLocation()
  if (loading) return <PageLoader />
  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
  if (user.role !== role) return <NoAccess home={homeFor(user)} />
  return <AppShell />
}

function GuestOnly({ children }) {
  const { user, loading } = useAuth()
  if (loading) return <PageLoader />
  return user ? <Navigate to={homeFor(user)} replace /> : children
}

export default function App() {
  return (
    <Suspense fallback={<PageLoader />}>
      <Routes>
        <Route path="/" element={<Landing />} />
        <Route path="/login" element={<GuestOnly><Login /></GuestOnly>} />
        <Route path="/register" element={<GuestOnly><Register /></GuestOnly>} />
        <Route path="/forgot-password" element={<ForgotPassword />} />
        <Route path="/reset-password" element={<ResetPassword />} />
        <Route path="/verify-email" element={<VerifyEmail />} />
        <Route path="/verify" element={<Verify />} />
        <Route path="/verify/:number" element={<Verify />} />

        <Route path="/student" element={<RequireRole role="student" />}>
          <Route index element={<StudentDashboard />} />
          <Route path="browse" element={<Browse />} />
          <Route path="postings/:id" element={<PostingDetail />} />
          <Route path="saved" element={<Saved />} />
          <Route path="applications" element={<MyApplications />} />
          <Route path="interviews" element={<MyInterviews />} />
          <Route path="offers" element={<MyOffers />} />
          <Route path="internship" element={<MyInternship />} />
          <Route path="profile" element={<StudentProfile />} />
          <Route path="notifications" element={<Notifications />} />
          <Route path="settings" element={<AccountSettings />} />
          <Route path="messages" element={<Messages />} />
          <Route path="announcements" element={<Announcements />} />
          <Route path="cases" element={<MyCases />} />
          <Route path="cases/:id" element={<CaseDetail back={{ to: '/student/cases', label: 'Disputes & reports' }} />} />
        </Route>

        <Route path="/company" element={<RequireRole role="company" />}>
          <Route index element={<CompanyDashboard />} />
          <Route path="profile" element={<CompanyProfile />} />
          <Route path="staff" element={<Staff />} />
          <Route path="postings" element={<Postings />} />
          <Route path="postings/new" element={<PostingForm />} />
          <Route path="postings/:id/edit" element={<PostingForm />} />
          <Route path="applications" element={<Applications />} />
          <Route path="applications/:id" element={<ApplicationDetail />} />
          <Route path="interviews" element={<Interviews />} />
          <Route path="offers" element={<Offers />} />
          <Route path="mentors" element={<Mentors />} />
          <Route path="interns" element={<Interns />} />
          <Route path="interns/:id" element={<InternWorkspace back={{ to: '/company/interns', label: 'All interns' }} />} />
          <Route path="approvals" element={<Approvals />} />
          <Route path="certificates" element={<CertificateRegistry role="company" />} />
          <Route path="disputes" element={<CaseQueue role="company" />} />
          <Route path="disputes/:id" element={<CaseDetail back={{ to: '/company/disputes', label: 'All disputes' }} />} />
          <Route path="reports" element={<CompanyReports />} />
          <Route path="messages" element={<Messages />} />
          <Route path="announcements" element={<Announcements />} />
          <Route path="cases" element={<MyCases />} />
          <Route path="cases/:id" element={<CaseDetail back={{ to: '/company/cases', label: 'Disputes & reports' }} />} />
          <Route path="notifications" element={<Notifications />} />
          <Route path="settings" element={<AccountSettings />} />
        </Route>

        <Route path="/admin" element={<RequireRole role="admin" />}>
          <Route index element={<AdminDashboard />} />
          <Route path="companies" element={<Companies />} />
          <Route path="users" element={<Users />} />
          <Route path="postings" element={<Moderation />} />
          <Route path="internships" element={<AdminInternships />} />
          <Route path="internships/:id" element={<InternWorkspace back={{ to: '/admin/internships', label: 'All internships' }} />} />
          <Route path="certificates" element={<CertificateRegistry role="admin" />} />
          <Route path="cases" element={<CaseQueue role="admin" />} />
          <Route path="cases/:id" element={<CaseDetail back={{ to: '/admin/cases', label: 'Disputes & reports' }} />} />
          <Route path="reports" element={<AdminReports />} />
          <Route path="announcements" element={<Announcements />} />
          <Route path="audit" element={<Audit />} />
          <Route path="settings" element={<SystemSettings />} />
          <Route path="notifications" element={<Notifications />} />
          <Route path="account" element={<AccountSettings />} />
        </Route>

        <Route path="/mentor" element={<RequireRole role="mentor" />}>
          <Route index element={<MentorDashboard />} />
          <Route path="interns" element={<MentorInterns />} />
          <Route path="interns/:id" element={<InternWorkspace back={{ to: '/mentor/interns', label: 'My interns' }} />} />
          <Route path="planner" element={<MentorPlanner />} />
          <Route path="reviews" element={<MentorReviews />} />
          <Route path="leave" element={<MentorLeave />} />
          <Route path="profile" element={<MentorProfile />} />
          <Route path="reports" element={<MentorReports />} />
          <Route path="messages" element={<Messages />} />
          <Route path="announcements" element={<Announcements />} />
          <Route path="cases" element={<MyCases />} />
          <Route path="cases/:id" element={<CaseDetail back={{ to: '/mentor/cases', label: 'Disputes & reports' }} />} />
          <Route path="notifications" element={<Notifications />} />
          <Route path="settings" element={<AccountSettings />} />
        </Route>

        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </Suspense>
  )
}
