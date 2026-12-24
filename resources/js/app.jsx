import React, { useCallback, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';

/*
|--------------------------------------------------------------------------
| Super Admin Imports
|--------------------------------------------------------------------------
*/

import SuperAdminHeader    from './components/super-admin/Header';
import SuperAdminSidebar   from './components/super-admin/Sidebar';
import SuperAdminBreadcrumb from './components/super-admin/Breadcrumb';
import SuperAdminFooter    from './components/super-admin/Footer';

import Dashboard         from './pages/super-admin/Dashboard';
import Login             from './pages/super-admin/auth/Login';
import ForgotPassword    from './pages/super-admin/auth/ForgotPassword';
import Profile           from './pages/super-admin/auth/Profile';
import SystemSettings    from './pages/super-admin/SystemSettings';
import GeneralSettings   from "./pages/super-admin/settings/GeneralSettings";
import DateTimeSettings  from "./pages/super-admin/settings/DateTimeSettings";
import EmailSMTP         from "./pages/super-admin/settings/EmailSMTP";
import FileStorage       from "./pages/super-admin/settings/FileStorage";
import SecuritySettings  from "./pages/super-admin/settings/SecuritySettings";
import ResetPassword     from "./pages/super-admin/auth/ResetPassword";
import Maintenance       from './pages/super-admin/settings/Maintenance';
import EmailDraftFormat  from './pages/super-admin/settings/EmailDraftFormat';
import CreateCompany     from './pages/super-admin/company/CreateCompany';
import EditCompany       from './pages/super-admin/company/EditCompany';
import Companies         from './pages/super-admin/company/Companies';
import CreateAdmin       from './pages/super-admin/admins/CreateAdmin';
import Admins            from './pages/super-admin/admins/Admins';
import EditAdmin         from './pages/super-admin/admins/EditAdmin';
import './pages/super-admin/settings/SettingsVisualConsistency.css';

/*
|--------------------------------------------------------------------------
| Company Real Estate Admin Imports
|--------------------------------------------------------------------------
*/

import CompanyHeader    from './components/company-realEstate/Header';
import CompanySidebar   from './components/company-realEstate/Sidebar';
import CompanyBreadcrumb from './components/company-realEstate/Breadcrumb';
import CompanyFooter    from './components/company-realEstate/Footer';
import CompanyDashboard from './pages/company-realEstate/Dashboard';
import CompanyProfile   from './pages/company-realEstate/admins/Profile';
import Branches         from './pages/company-realEstate/branches/Branches';
import CreateBranch     from './pages/company-realEstate/branches/CreateBranch';
import ViewBranch       from './pages/company-realEstate/branches/ViewBranch';
import SubAdmins        from './pages/company-realEstate/sub-admins/SubAdmins';
import CreateSubAdmin   from './pages/company-realEstate/sub-admins/CreateSubAdmin';
import ViewSubAdmin     from './pages/company-realEstate/sub-admins/ViewSubAdmin';
import Departments     from './pages/company-realEstate/departments/Departments';
import CreateDepartment from './pages/company-realEstate/departments/CreateDepartment';
import ViewDepartment   from './pages/company-realEstate/departments/ViewDepartment';
import Designations     from './pages/company-realEstate/designation/Designations';
import CreateDesignation from './pages/company-realEstate/designation/CreateDesignation';
import ViewDesignation   from './pages/company-realEstate/designation/ViewDesignation';
import Grades            from './pages/company-realEstate/grades/Grades';
import CreateGrade       from './pages/company-realEstate/grades/CreateGrade';
import ViewGrade         from './pages/company-realEstate/grades/ViewGrade';
import Applications      from './pages/company-realEstate/hiring-process/applications/Applications';
import CreateApplication from './pages/company-realEstate/hiring-process/applications/CreateApplication';
import ViewApplication   from './pages/company-realEstate/hiring-process/applications/ViewApplication';
import Interviews        from './pages/company-realEstate/hiring-process/interviews/Interviews';
import BgvCandidates     from './pages/company-realEstate/hiring-process/bgv/BgvCandidates';
import BgvCandidateDetails from './pages/company-realEstate/hiring-process/bgv/BgvCandidateDetails';
import OfferLetterTemplates from './pages/company-realEstate/hiring-process/offer-letter-templates/OfferLetterTemplates';
import Candidates from './pages/company-realEstate/hiring-process/candidates/Candidates';
import CandidateDetails from './pages/company-realEstate/hiring-process/candidates/CandidateDetails';
import CreateCandidate from './pages/company-realEstate/hiring-process/candidates/CreateCandidate';
import Employees from './pages/company-realEstate/employees/Employees';
import EmployeeDetails from './pages/company-realEstate/employees/EmployeeDetails';
import EmployeeEdit from './pages/company-realEstate/employees/EmployeeEdit';
import EmployeeCodeSettings from './pages/company-realEstate/EmployeeCodeSettings';
import EmployeeLogin from './pages/company-realEstate/employees/EmployeeLogin';
import EmployeePortal from './pages/company-realEstate/employees/EmployeePortal';
import ScheduleInterview from './pages/company-realEstate/hiring-process/interviews/ScheduleInterview';
import TechnicalEvaluationPage from './pages/company-realEstate/hiring-process/interviews/TechnicalEvaluationPage';
import ManagementEvaluationPage from './pages/company-realEstate/hiring-process/interviews/ManagementEvaluationPage';
import AdminApprovalAction from './pages/company-realEstate/hiring-process/interviews/AdminApprovalAction';

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Read the stored user_type from storage.
 * Returns 'super_admin' | 'admin' | null
 */
function getStoredUserType() {
    try {
        const raw =
            localStorage.getItem('user') ||
            sessionStorage.getItem('user');
        if (!raw) return null;
        const user = JSON.parse(raw);
        if (!user?.user_type) return null;
        return String(user.user_type).toLowerCase().replace(/\s+/g, '_');
    } catch {
        return null;
    }
}

/**
 * Read active company from storage.
 */
function getStoredCompany() {
    try {
        const raw =
            localStorage.getItem('active_company') ||
            sessionStorage.getItem('active_company');
        if (!raw) return null;
        return JSON.parse(raw);
    } catch {
        return null;
    }
}

function App() {

    const [currentPath, setCurrentPath] = useState(
        window.location.pathname
    );

    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [sidebarCollapsed, setSidebarCollapsed] = useState(false);

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    */

    const [isAuthenticated, setIsAuthenticated] = useState(
        !!localStorage.getItem('auth_token') ||
        !!sessionStorage.getItem('auth_token')
    );

    const [userType, setUserType] = useState(getStoredUserType);


    /*
    |--------------------------------------------------------------------------
    | Browser Back / Forward
    |--------------------------------------------------------------------------
    */

    useEffect(() => {

        const handlePopState = () => {
            setCurrentPath(window.location.pathname);
        };

        window.addEventListener('popstate', handlePopState);

        return () => {
            window.removeEventListener('popstate', handlePopState);
        };

    }, []);


    /*
    |--------------------------------------------------------------------------
    | Navigation
    |--------------------------------------------------------------------------
    */

    const navigateTo = (path) => {

        window.history.pushState({}, '', path);

        setCurrentPath(path);

    };


    /*
    |--------------------------------------------------------------------------
    | Login
    |--------------------------------------------------------------------------
    | After login the Login page stores the user object in storage.
    | We read user_type to decide which layout to use.
    */

    const handleLogin = (user, company) => {

        setIsAuthenticated(true);

        const rawType = user?.user_type || getStoredUserType();
        const type = rawType
            ? String(rawType).toLowerCase().replace(/\s+/g, '_')
            : null;

        setUserType(type);

        if (type === 'admin') {
            navigateTo('/company/dashboard');
        } else {
            navigateTo('/dashboard');
        }
    };

    const handleEmployeeLogin = () => {
        setIsAuthenticated(true);
        setUserType('employee');
        navigateTo('/employee/dashboard');
    };

    const handleEmployeeLogout = useCallback(() => {
        localStorage.removeItem('auth_token');
        sessionStorage.removeItem('auth_token');
        localStorage.removeItem('user');
        sessionStorage.removeItem('user');
        localStorage.removeItem('active_company');
        sessionStorage.removeItem('active_company');
        setIsAuthenticated(false);
        setUserType(null);
        window.history.pushState({}, '', '/employee/login');
        setCurrentPath('/employee/login');
    }, []);


    /*
    |--------------------------------------------------------------------------
    | Logout
    |--------------------------------------------------------------------------
    */

    const handleLogout = () => {

        localStorage.removeItem('auth_token');
        sessionStorage.removeItem('auth_token');

        localStorage.removeItem('user');
        sessionStorage.removeItem('user');

        localStorage.removeItem('active_company');
        sessionStorage.removeItem('active_company');

        setIsAuthenticated(false);
        setUserType(null);

        navigateTo('/');
    };


    /*
    |--------------------------------------------------------------------------
    | Public Pages (shared for both admin types)
    |--------------------------------------------------------------------------
    */

    if (currentPath === '/forgot-password') {

        return (
            <ForgotPassword
                onBackToLogin={() => navigateTo('/')}
            />
        );
    }

    if (currentPath === '/reset-password') {

        return (
            <ResetPassword
                navigateTo={navigateTo}
            />
        );
    }

    if (currentPath === '/hiring-approval/action' || currentPath.startsWith('/hiring-approval/')) {

        return (
            <AdminApprovalAction
                navigateTo={navigateTo}
            />
        );
    }

    if (/^\/api\/technical-evaluations\/(?:[A-Za-z0-9_-]+|\d+\/\d+)$/.test(currentPath)) {
        return <TechnicalEvaluationPage />;
    }

    if (/^\/api\/management-evaluations\/[A-Za-z0-9_-]+$/.test(currentPath)) {
        return <ManagementEvaluationPage />;
    }

    if (currentPath === '/employee/login') {
        if (isAuthenticated && userType === 'employee') {
            navigateTo('/employee/dashboard');

            return null;
        }

        return (
            <EmployeeLogin
                navigateTo={navigateTo}
                onLogin={handleEmployeeLogin}
            />
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Company Admin Pages
    |--------------------------------------------------------------------------
    */

    const isCompanyAppPage =
        currentPath === '/company/dashboard' ||
        currentPath.startsWith('/company/');
    const isEmployeeDashboard = currentPath === '/employee/dashboard';

    /*
    |--------------------------------------------------------------------------
    | Super Admin Protected Pages
    |--------------------------------------------------------------------------
    */

    const editAdminMatch = currentPath.match(
        /^\/administrators\/(\d+)\/edit$/
    );
    const isAdministratorPage =
        currentPath === '/administrators' ||
        currentPath === '/administrators/create' ||
        Boolean(editAdminMatch);
    const isSuperAdminAppPage = [
        '/dashboard',
        '/profile',
        '/profile/projects',
    ].includes(currentPath) || currentPath.startsWith('/system-settings')
    || currentPath === '/companies'
    || currentPath === '/companies/create'
    || currentPath.startsWith('/companies/')
    || isAdministratorPage;
    const editCompanyMatch = currentPath.match(
        /^\/companies\/(\d+)\/edit$/
    );

    const isAppPage = isSuperAdminAppPage || isCompanyAppPage || isEmployeeDashboard;


    /*
    |--------------------------------------------------------------------------
    | Protect Application Pages
    |--------------------------------------------------------------------------
    */

    if (isAppPage && !isAuthenticated) {

        navigateTo(isEmployeeDashboard ? '/employee/login' : '/');

        return null;
    }

    if (userType === 'employee' && !isEmployeeDashboard) {
        navigateTo('/employee/dashboard');

        return null;
    }

    if (isEmployeeDashboard && userType !== 'employee') {
        navigateTo(userType === 'admin' ? '/company/dashboard' : '/dashboard');

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | Login Page
    |--------------------------------------------------------------------------
    */

    if (!isAppPage) {

        return (
            <Login
                onLogin={handleLogin}
                onForgotPassword={() =>
                    navigateTo('/forgot-password')
                }
            />
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Sidebar Toggle Handler (shared)
    |--------------------------------------------------------------------------
    */

    const handleMenuClick = () => {

        if (window.innerWidth <= 768) {

            setSidebarOpen((isOpen) => !isOpen);

            return;
        }

        setSidebarCollapsed((isCollapsed) => !isCollapsed);
    };


    const handleSidebarClose = () => {

        setSidebarOpen(false);
    };

    if (isEmployeeDashboard) {
        return <EmployeePortal onLogout={handleEmployeeLogout} />;
    }


    /*
    |--------------------------------------------------------------------------
    | Company Real Estate Admin Layout
    |--------------------------------------------------------------------------
    */

    if (isCompanyAppPage || userType === 'admin') {

        const storedUser = JSON.parse(
            localStorage.getItem('user') ||
            sessionStorage.getItem('user') ||
            '{}'
        );

        const storedCompany = getStoredCompany();

        return (

            <div
                className={`company-re-app ${
                    sidebarCollapsed
                        ? 'company-re-app--sidebar-collapsed'
                        : ''
                }`}
            >

                {/* HEADER */}

                <CompanyHeader
                    onMenuClick={handleMenuClick}
                    onProfileClick={() => navigateTo('/company/profile')}
                    onLogout={handleLogout}
                    adminName={storedUser.name || 'Company Admin'}
                    adminRole={storedCompany?.name || 'Administrator'}
                />


                {/* SIDEBAR */}

                <CompanySidebar
                    isOpen={sidebarOpen}
                    isCollapsed={sidebarCollapsed}
                    onClose={handleSidebarClose}
                    onNavigate={navigateTo}
                    currentPath={currentPath}
                    company={storedCompany}
                />


                {/* MAIN */}

                <main className="company-re-main">

                    {(() => {
                        const editBranchMatch = currentPath.match(/^\/company\/branches\/(\d+)\/edit$/);
                        const isBranchEdit = Boolean(editBranchMatch);
                        const viewBranchMatch = currentPath.match(/^\/company\/branches\/(\d+)(\/view)?$/);
                        const isBranchView = Boolean(viewBranchMatch) && !isBranchEdit;
                        const isBranchCreate = currentPath === '/company/branches/create';
                        const isBranchList = currentPath === '/company/branches';

                        const editSubAdminMatch = currentPath.match(/^\/company\/sub-admins\/(\d+)\/edit$/);
                        const isSubAdminEdit = Boolean(editSubAdminMatch);
                        const viewSubAdminMatch = currentPath.match(/^\/company\/sub-admins\/(\d+)(\/view)?$/);
                        const isSubAdminView = Boolean(viewSubAdminMatch) && !isSubAdminEdit;
                        const isSubAdminCreate = currentPath === '/company/sub-admins/create';
                        const isSubAdminList = currentPath === '/company/sub-admins';

                        const editDepartmentMatch = currentPath.match(/^\/company\/departments\/(\d+)\/edit$/);
                        const isDepartmentEdit = Boolean(editDepartmentMatch);
                        const viewDepartmentMatch = currentPath.match(/^\/company\/departments\/(\d+)(\/view)?$/);
                        const isDepartmentView = Boolean(viewDepartmentMatch) && !isDepartmentEdit;
                        const isDepartmentCreate = currentPath === '/company/departments/create';
                        const isDepartmentList = currentPath === '/company/departments';

                        const editDesignationMatch = currentPath.match(/^\/company\/designations\/(\d+)\/edit$/);
                        const isDesignationEdit = Boolean(editDesignationMatch);
                        const viewDesignationMatch = currentPath.match(/^\/company\/designations\/(\d+)(\/view)?$/);
                        const isDesignationView = Boolean(viewDesignationMatch) && !isDesignationEdit;
                        const isDesignationCreate = currentPath === '/company/designations/create';
                        const isDesignationList = currentPath === '/company/designations';

                        const editGradeMatch = currentPath.match(/^\/company\/grades\/(\d+)\/edit$/);
                        const isGradeEdit = Boolean(editGradeMatch);
                        const viewGradeMatch = currentPath.match(/^\/company\/grades\/(\d+)(\/view)?$/);
                        const isGradeView = Boolean(viewGradeMatch) && !isGradeEdit;
                        const isGradeCreate = currentPath === '/company/grades/create';
                        const isGradeList = currentPath === '/company/grades';

                        const editApplicationMatch = currentPath.match(/^\/company\/hiring-process\/applications\/(\d+)\/edit$/);
                        const isApplicationEdit = Boolean(editApplicationMatch);
                        const viewApplicationMatch = currentPath.match(/^\/company\/hiring-process\/applications\/(\d+)(\/view)?$/);
                        const isApplicationView = Boolean(viewApplicationMatch) && !isApplicationEdit;
                        const isApplicationCreate = currentPath === '/company/hiring-process/applications/create';
                        const isApplicationList = currentPath === '/company/hiring-process/applications' || currentPath === '/company/hiring-process';

                        const isInterviewSchedule = currentPath === '/company/hiring-process/interviews/schedule' || currentPath.startsWith('/company/hiring-process/interviews/schedule');
                        const isInterviewList = currentPath === '/company/hiring-process/interviews';
                        const routePath = currentPath.split('?')[0];
                        const isEmployeeCodeSettings = routePath === '/company/employee-code-settings';
                        const isOfferLetterTemplates = routePath === '/company/hiring-process/offer-letter-templates';
                        const isEmployees = routePath === '/company/employees';
                        const employeeEditMatch = routePath.match(/^\/company\/employees\/(\d+)\/edit$/);
                        const isEmployeeEdit = Boolean(employeeEditMatch);
                        const employeeDetailsMatch = routePath.match(/^\/company\/employees\/(\d+)$/);
                        const isEmployeeDetails = Boolean(employeeDetailsMatch);
                        const isCandidates = routePath === '/company/candidates';
                        const candidateEditMatch = routePath.match(/^\/company\/candidates\/(\d+)\/edit$/);
                        const isCandidateEdit = Boolean(candidateEditMatch);
                        const candidateDetailsMatch = routePath.match(/^\/company\/candidates\/(\d+)$/);
                        const isCandidateDetails = Boolean(candidateDetailsMatch);
                        const candidateCreateMatch = routePath.match(/^\/company\/candidates\/create\/(\d+)$/);
                        const isCandidateCreate = Boolean(candidateCreateMatch);
                        const bgvDetailsMatch = routePath.match(/^\/company\/hiring-process\/bgv\/(\d+)$/);
                        const isBgvDetails = Boolean(bgvDetailsMatch);
                        const isBgvList = routePath === '/company/hiring-process/bgv';

                        let breadcrumbTitle = storedCompany?.name
                            ? `${storedCompany.name} Dashboard`
                            : "Company Dashboard";
                        let breadcrumbItems = [
                            { label: 'Dashboard', path: '/company/dashboard' },
                        ];

                        if (currentPath.startsWith('/company/profile')) {
                            breadcrumbTitle = "My Profile";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Profile', path: '/company/profile' },
                            ];
                        } else if (isBranchCreate) {
                            breadcrumbTitle = "Create Branch";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Branches', path: '/company/branches' },
                                { label: 'Create', path: '/company/branches/create' },
                            ];
                        } else if (isBranchEdit) {
                            breadcrumbTitle = "Edit Branch";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Branches', path: '/company/branches' },
                                { label: 'Edit', path: currentPath },
                            ];
                        } else if (isBranchView) {
                            breadcrumbTitle = "Branch Details";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Branches', path: '/company/branches' },
                                { label: 'Details', path: currentPath },
                            ];
                        } else if (isBranchList) {
                            breadcrumbTitle = "Branches";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Branches', path: '/company/branches' },
                            ];
                        } else if (isSubAdminCreate) {
                            breadcrumbTitle = "Create Sub Admin";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Sub Admins', path: '/company/sub-admins' },
                                { label: 'Create', path: '/company/sub-admins/create' },
                            ];
                        } else if (isSubAdminEdit) {
                            breadcrumbTitle = "Edit Sub Admin";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Sub Admins', path: '/company/sub-admins' },
                                { label: 'Edit', path: currentPath },
                            ];
                        } else if (isSubAdminView) {
                            breadcrumbTitle = "Sub Admin Details";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Sub Admins', path: '/company/sub-admins' },
                                { label: 'Details', path: currentPath },
                            ];
                        } else if (isSubAdminList) {
                            breadcrumbTitle = "Sub Admins";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Sub Admins', path: '/company/sub-admins' },
                            ];
                        } else if (isDepartmentCreate) {
                            breadcrumbTitle = "Create Department";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Departments', path: '/company/departments' },
                                { label: 'Create', path: '/company/departments/create' },
                            ];
                        } else if (isDepartmentEdit) {
                            breadcrumbTitle = "Edit Department";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Departments', path: '/company/departments' },
                                { label: 'Edit', path: currentPath },
                            ];
                        } else if (isDepartmentView) {
                            breadcrumbTitle = "Department Details";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Departments', path: '/company/departments' },
                                { label: 'Details', path: currentPath },
                            ];
                        } else if (isDepartmentList) {
                            breadcrumbTitle = "Departments";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Departments', path: '/company/departments' },
                            ];
                        } else if (isDesignationCreate) {
                            breadcrumbTitle = "Create Designation";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Designations', path: '/company/designations' },
                                { label: 'Create', path: '/company/designations/create' },
                            ];
                        } else if (isDesignationEdit) {
                            breadcrumbTitle = "Edit Designation";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Designations', path: '/company/designations' },
                                { label: 'Edit', path: currentPath },
                            ];
                        } else if (isDesignationView) {
                            breadcrumbTitle = "Designation Details";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Designations', path: '/company/designations' },
                                { label: 'Details', path: currentPath },
                            ];
                        } else if (isDesignationList) {
                            breadcrumbTitle = "Designations";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Designations', path: '/company/designations' },
                            ];
                        } else if (isGradeCreate) {
                            breadcrumbTitle = "Create Grade";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Grades', path: '/company/grades' },
                                { label: 'Create', path: '/company/grades/create' },
                            ];
                        } else if (isGradeEdit) {
                            breadcrumbTitle = "Edit Grade";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Grades', path: '/company/grades' },
                                { label: 'Edit', path: currentPath },
                            ];
                        } else if (isGradeView) {
                            breadcrumbTitle = "Grade Details";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Grades', path: '/company/grades' },
                                { label: 'Details', path: currentPath },
                            ];
                        } else if (isGradeList) {
                            breadcrumbTitle = "Job Grades & Levels";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Grades', path: '/company/grades' },
                            ];
                        } else if (isApplicationCreate) {
                            breadcrumbTitle = "New Job Application";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Hiring Process', path: '/company/hiring-process/applications' },
                                { label: 'Applications', path: '/company/hiring-process/applications' },
                                { label: 'Create', path: currentPath },
                            ];
                        } else if (isApplicationEdit) {
                            breadcrumbTitle = "Edit Application";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Hiring Process', path: '/company/hiring-process/applications' },
                                { label: 'Applications', path: '/company/hiring-process/applications' },
                                { label: 'Edit', path: currentPath },
                            ];
                        } else if (isApplicationView) {
                            breadcrumbTitle = "Application Details";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Hiring Process', path: '/company/hiring-process/applications' },
                                { label: 'Applications', path: '/company/hiring-process/applications' },
                                { label: 'Details', path: currentPath },
                            ];
                        } else if (isApplicationList) {
                            breadcrumbTitle = "Job Applications";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Hiring Process', path: '/company/hiring-process/applications' },
                                { label: 'Applications', path: '/company/hiring-process/applications' },
                            ];
                        } else if (isEmployeeCodeSettings) {
                            breadcrumbTitle = "Employee Code Settings";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Organization Setup', path: '/company/employee-code-settings' },
                                { label: 'Employee Code Settings', path: '/company/employee-code-settings' },
                            ];
                        } else if (isOfferLetterTemplates) {
                            breadcrumbTitle = "Offer Letter Templates";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Hiring Process', path: '/company/hiring-process/applications' },
                                { label: 'Offer Letter Templates', path: currentPath },
                            ];
                        } else if (isEmployees) {
                            breadcrumbTitle = "Employees";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Hiring Process', path: '/company/hiring-process/applications' },
                                { label: 'Employees', path: currentPath },
                            ];
                        } else if (isBgvList) {
                            breadcrumbTitle = "Background Verification";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Hiring Process', path: '/company/hiring-process/applications' },
                                { label: 'Background Verification', path: currentPath },
                            ];
                        } else if (isBgvDetails) {
                            breadcrumbTitle = "BGV Candidate Details";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Hiring Process', path: '/company/hiring-process/applications' },
                                { label: 'Background Verification', path: `/company/hiring-process/bgv${window.location.search}` },
                                { label: 'Candidate Details', path: currentPath },
                            ];
                        } else if (isInterviewSchedule) {
                            breadcrumbTitle = "Schedule Interview";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Hiring Process', path: '/company/hiring-process/applications' },
                                { label: 'Interviews', path: '/company/hiring-process/interviews' },
                                { label: 'Schedule', path: currentPath },
                            ];
                        } else if (isInterviewList) {
                            breadcrumbTitle = "Interview Schedules";
                            breadcrumbItems = [
                                { label: 'Dashboard', path: '/company/dashboard' },
                                { label: 'Hiring Process', path: '/company/hiring-process/applications' },
                                { label: 'Interviews', path: '/company/hiring-process/interviews' },
                            ];
                        }

                        return (
                            <>
                                <CompanyBreadcrumb
                                    title={breadcrumbTitle}
                                    items={breadcrumbItems}
                                />

                                <div className="company-re-page">
                                    {currentPath.startsWith('/company/profile') ? (
                                        <CompanyProfile
                                            currentPath={currentPath}
                                            onNavigate={navigateTo}
                                        />
                                    ) : isBranchCreate ? (
                                        <CreateBranch
                                            navigateTo={navigateTo}
                                            mode="create"
                                            company={storedCompany}
                                        />
                                    ) : isBranchEdit ? (
                                        <CreateBranch
                                            navigateTo={navigateTo}
                                            mode="edit"
                                            branchId={editBranchMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isBranchView ? (
                                        <ViewBranch
                                            navigateTo={navigateTo}
                                            branchId={viewBranchMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isBranchList ? (
                                        <Branches
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : isSubAdminCreate ? (
                                        <CreateSubAdmin
                                            navigateTo={navigateTo}
                                            mode="create"
                                            company={storedCompany}
                                        />
                                    ) : isSubAdminEdit ? (
                                        <CreateSubAdmin
                                            navigateTo={navigateTo}
                                            mode="edit"
                                            subAdminId={editSubAdminMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isSubAdminView ? (
                                        <ViewSubAdmin
                                            navigateTo={navigateTo}
                                            subAdminId={viewSubAdminMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isSubAdminList ? (
                                        <SubAdmins
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : isDepartmentCreate ? (
                                        <CreateDepartment
                                            navigateTo={navigateTo}
                                            mode="create"
                                            company={storedCompany}
                                        />
                                    ) : isDepartmentEdit ? (
                                        <CreateDepartment
                                            navigateTo={navigateTo}
                                            mode="edit"
                                            departmentId={editDepartmentMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isDepartmentView ? (
                                        <ViewDepartment
                                            navigateTo={navigateTo}
                                            departmentId={viewDepartmentMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isDepartmentList ? (
                                        <Departments
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : isDesignationCreate ? (
                                        <CreateDesignation
                                            navigateTo={navigateTo}
                                            mode="create"
                                            company={storedCompany}
                                        />
                                    ) : isDesignationEdit ? (
                                        <CreateDesignation
                                            navigateTo={navigateTo}
                                            mode="edit"
                                            designationId={editDesignationMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isDesignationView ? (
                                        <ViewDesignation
                                            navigateTo={navigateTo}
                                            designationId={viewDesignationMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isDesignationList ? (
                                        <Designations
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : isGradeCreate ? (
                                        <CreateGrade
                                            navigateTo={navigateTo}
                                            mode="create"
                                            company={storedCompany}
                                        />
                                    ) : isGradeEdit ? (
                                        <CreateGrade
                                            navigateTo={navigateTo}
                                            mode="edit"
                                            gradeId={editGradeMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isGradeView ? (
                                        <ViewGrade
                                            navigateTo={navigateTo}
                                            gradeId={viewGradeMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isGradeList ? (
                                        <Grades
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : isApplicationCreate ? (
                                        <CreateApplication
                                            navigateTo={navigateTo}
                                            mode="create"
                                            company={storedCompany}
                                        />
                                    ) : isApplicationEdit ? (
                                        <CreateApplication
                                            navigateTo={navigateTo}
                                            mode="edit"
                                            applicationId={editApplicationMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isApplicationView ? (
                                        <ViewApplication
                                            navigateTo={navigateTo}
                                            applicationId={viewApplicationMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isApplicationList ? (
                                        <Applications
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : isEmployeeCodeSettings ? (
                                        <EmployeeCodeSettings company={storedCompany} />
                                    ) : isOfferLetterTemplates ? (
                                        <OfferLetterTemplates company={storedCompany} />
                                    ) : isEmployeeDetails ? (
                                        <EmployeeDetails
                                            navigateTo={navigateTo}
                                            employeeId={employeeDetailsMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isEmployeeEdit ? (
                                        <EmployeeEdit
                                            navigateTo={navigateTo}
                                            employeeId={employeeEditMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isEmployees ? (
                                        <Employees
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : isCandidateEdit ? (
                                        <CreateCandidate
                                            navigateTo={navigateTo}
                                            candidateId={candidateEditMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isCandidateDetails ? (
                                        <CandidateDetails
                                            navigateTo={navigateTo}
                                            candidateId={candidateDetailsMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isCandidateCreate ? (
                                        <CreateCandidate
                                            navigateTo={navigateTo}
                                            offerLetterId={candidateCreateMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isCandidates ? (
                                        <Candidates
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : isBgvDetails ? (
                                        <BgvCandidateDetails
                                            navigateTo={navigateTo}
                                            caseId={bgvDetailsMatch[1]}
                                            company={storedCompany}
                                        />
                                    ) : isBgvList ? (
                                        <BgvCandidates
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : isInterviewSchedule ? (
                                        <ScheduleInterview
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : isInterviewList ? (
                                        <Interviews
                                            navigateTo={navigateTo}
                                            company={storedCompany}
                                        />
                                    ) : (
                                        <CompanyDashboard company={storedCompany} />
                                    )}
                                </div>
                            </>
                        );
                    })()}

                </main>


                {/* FOOTER */}

                <CompanyFooter />

            </div>
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Super Admin Layout
    |--------------------------------------------------------------------------
    */

    return (

        <div
            className={`super-admin-app ${
                sidebarCollapsed
                    ? 'super-admin-app--sidebar-collapsed'
                    : ''
            }`}
        >

            {/* HEADER */}

            <SuperAdminHeader
                onMenuClick={handleMenuClick}
                onProfileClick={() => navigateTo('/profile')}
                onLogout={handleLogout}
                adminName="Super Admin"
                adminRole="Administrator"
            />


            {/* SIDEBAR */}

            <SuperAdminSidebar
                isOpen={sidebarOpen}
                isCollapsed={sidebarCollapsed}
                onClose={handleSidebarClose}
                onNavigate={navigateTo}
                currentPath={currentPath}
            />


            {/* MAIN */}

            <main className="super-admin-main">

                <SuperAdminBreadcrumb
                    title={
                        currentPath.startsWith('/profile')
                            ? 'My Profile'
                            : currentPath.startsWith('/system-settings')
                                ? 'System Settings'
                            : 'Super Admin Dashboard'
                    }
                    items={[
                        {
                            label:
                                currentPath.startsWith('/profile')
                                    ? 'Profile'
                                    : currentPath.startsWith('/system-settings')
                                        ? 'System Settings'
                                    : 'Dashboard',

                            path:
                                currentPath.startsWith('/profile')
                                    ? '/profile'
                                    : currentPath.startsWith('/system-settings')
                                        ? '/system-settings'
                                    : '/dashboard',
                        },
                        ...(currentPath === '/system-settings/general'
                            ? [
                                {
                                    label: 'General Settings',
                                    path: '/system-settings/general',
                                },
                            ]
                            : currentPath === '/system-settings/date-time'
                                ? [
                                    {
                                        label: 'Date & Time',
                                        path: '/system-settings/date-time',
                                    },
                                ]
                            : currentPath === '/system-settings/email-smtp'
                                ? [
                                    {
                                        label: 'Email / SMTP',
                                        path: '/system-settings/email-smtp',
                                    },
                                ]
                            : currentPath === '/system-settings/file-storage'
                                ? [
                                    {
                                        label: 'File & Storage',
                                        path: '/system-settings/file-storage',
                                    },
                                ]
                            : currentPath === '/system-settings/security'
                                ? [
                                    {
                                        label: 'Security',
                                        path: '/system-settings/security',
                                    },
                                ]
                            : []),
                    ]}
                />


                <div className="super-admin-page">

                    {currentPath.startsWith('/profile') ? (

                        <Profile
                            currentPath={currentPath}
                            onNavigate={navigateTo}
                        />

                     ) : currentPath === '/system-settings/general' ? (

                        <GeneralSettings
                            onNavigate={navigateTo}
                        />

                    ) : currentPath === '/system-settings/date-time' ? (

                        <DateTimeSettings
                            onNavigate={navigateTo}
                        />

                    ) : currentPath === '/system-settings/email-smtp' ? (

                        <EmailSMTP
                            onNavigate={navigateTo}
                        />

                    ) : currentPath === '/system-settings/file-storage' ? (

                        <FileStorage />

                    ) : currentPath === '/system-settings/security' ? (

                        <SecuritySettings />

                    ) :  currentPath === '/system-settings/maintenance' ? (

                        <Maintenance />

                    ) : currentPath === '/system-settings/email-drafts' ? (

                        <EmailDraftFormat />

                    ) :currentPath === '/system-settings' ? (

                        <SystemSettings
                            onNavigate={navigateTo}
                        />


                    ): currentPath === '/companies' ? (
                         <Companies
                            navigateTo={navigateTo}
                        />

                    )  : currentPath === '/companies/create' ? (

                        <CreateCompany
                            navigateTo={navigateTo}
                        />

                    ) : editCompanyMatch ? (

                        <EditCompany
                            companyId={editCompanyMatch[1]}
                            navigateTo={navigateTo}
                        />

                    ) : currentPath === '/administrators/create' ? (

                        <CreateAdmin
                            onBack={() => navigateTo('/administrators')}
                        />

                    ) : currentPath === '/administrators' ? (

                        <Admins navigateTo={navigateTo} />

                    ) : editAdminMatch ? (

                        <EditAdmin
                            adminId={editAdminMatch[1]}
                            navigateTo={navigateTo}
                        />

                    ): (

                        <Dashboard />

                    )}

                </div>

            </main>


            {/* FOOTER */}

            <SuperAdminFooter />

        </div>
    );
}


const rootElement = document.getElementById('app');

if (rootElement) {

    createRoot(rootElement).render(
        <React.StrictMode>
            <App />
        </React.StrictMode>
    );

}