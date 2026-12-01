import React, { useEffect, useRef, useState } from "react";
import {
    ArrowLeft,
    Award,
    Ban,
    Briefcase,
    Building2,
    Calendar,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock,
    ExternalLink,
    Eye,
    FileText,
    Filter,
    FolderTree,
    GitBranch,
    GraduationCap,
    Loader2,
    Mail,
    MapPin,
    MoreVertical,
    Pencil,
    Phone,
    Plus,
    RotateCcw,
    Search,
    Tag,
    Trash2,
    UserCheck,
    Users,
    X,
} from "lucide-react";

import api from "../../../../services/api";
import sweetAlert from "../../../../utils/sweetAlert";
import "./Applications.css";

const PAGE_SIZE = 10;

const formatDate = (dateString) => {
    if (!dateString) return "N/A";
    try {
        const d = new Date(dateString);
        return d.toLocaleDateString("en-US", {
            year: "numeric",
            month: "short",
            day: "numeric",
        });
    } catch {
        return dateString;
    }
};

const formatCTC = (val) => {
    if (val === null || val === undefined || val === "") return "N/A";
    const num = Number(val);
    if (isNaN(num)) return val;
    return `₹${num.toLocaleString()} LPA`;
};

const hasScheduledRoundOne = (application) =>
    Array.isArray(application?.interview_schedules)
        ? application.interview_schedules.some(
            (schedule) => schedule.round_type === "written"
                && schedule.status !== "expired"
                && schedule.round_status !== "expired"
                && !schedule.is_expired
        )
        : false;

export default function Applications({ navigateTo, company }) {
    // Resolve active company from props or storage
    const activeCompany = company || (() => {
        try {
            const raw =
                localStorage.getItem("active_company") ||
                sessionStorage.getItem("active_company");
            return raw ? JSON.parse(raw) : null;
        } catch {
            return null;
        }
    })();

    const getCompanyHeaders = () => {
        const headers = {};
        if (activeCompany?.id) {
            headers["X-Company-Id"] = String(activeCompany.id);
        }
        return headers;
    };

    const [applications, setApplications] = useState([]);
    const [departments, setDepartments] = useState([]);
    const [stats, setStats] = useState({
        total: 0,
        shortlisted: 0,
        screening: 0,
        interview: 0,
        hired: 0,
        rejected: 0,
    });

    const [isLoading, setIsLoading] = useState(true);
    const [search, setSearch] = useState("");
    const [debouncedSearch, setDebouncedSearch] = useState("");
    const [statusFilter, setStatusFilter] = useState("all");
    const [stageFilter, setStageFilter] = useState("all");
    const [departmentFilter, setDepartmentFilter] = useState("all");
    const [currentPage, setCurrentPage] = useState(1);
    const [pagination, setPagination] = useState({
        current_page: 1,
        last_page: 1,
        total: 0,
    });

    // Floating action menu state
    const [openMenuId, setOpenMenuId] = useState(null);
    const [actionMenuPosition, setActionMenuPosition] = useState({ top: 0, left: 0 });
    const actionMenuRef = useRef(null);

    // Live search debounce (300ms)
    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedSearch(search);
            setCurrentPage(1);
        }, 300);

        return () => clearTimeout(timer);
    }, [search]);

    // Load active departments for dropdown filter
    useEffect(() => {
        let isMounted = true;
        const fetchDepartments = async () => {
            try {
                const response = await api.get("/company/departments", {
                    params: { per_page: 100, status: "active" },
                    headers: getCompanyHeaders(),
                });
                if (isMounted && response.data?.success) {
                    setDepartments(response.data.data || []);
                }
            } catch (err) {
                console.warn("Unable to fetch departments for application filters:", err);
            }
        };
        fetchDepartments();
        return () => {
            isMounted = false;
        };
    }, [activeCompany?.id]);

    // Load applications list & stats
    const loadApplications = async (
        page = 1,
        searchQuery = debouncedSearch,
        status = statusFilter,
        stage = stageFilter,
        deptId = departmentFilter
    ) => {
        setIsLoading(true);
        try {
            const params = {
                page,
                per_page: PAGE_SIZE,
            };
            if (activeCompany?.id) {
                params.company_id = activeCompany.id;
            }
            const query = typeof searchQuery === "string" ? searchQuery.trim() : "";
            if (query) params.search = query;
            if (status !== "all") params.status = status;
            if (stage !== "all") params.stage = stage;
            if (deptId !== "all") params.department_id = deptId;

            const response = await api.get("/company/hiring-process/applications", {
                params,
                headers: getCompanyHeaders(),
            });

            if (response.data?.success) {
                setApplications(response.data.data || []);
                if (response.data.stats) {
                    setStats(response.data.stats);
                }
                if (response.data.pagination) {
                    setPagination(response.data.pagination);
                }
            } else {
                setApplications([]);
            }
        } catch (error) {
            console.error("Unable to load job applications:", error);
            sweetAlert.error("Unable to load job applications list.");
            setApplications([]);
        } finally {
            setIsLoading(false);
        }
    };

    // Reload applications when filters or page changes
    useEffect(() => {
        loadApplications(currentPage, debouncedSearch, statusFilter, stageFilter, departmentFilter);
    }, [currentPage, statusFilter, stageFilter, departmentFilter, debouncedSearch, activeCompany?.id]);

    // Handle outside click for action menu
    useEffect(() => {
        const handleClickOutside = (e) => {
            if (actionMenuRef.current && !actionMenuRef.current.contains(e.target)) {
                setOpenMenuId(null);
            }
        };

        document.addEventListener("click", handleClickOutside);
        return () => document.removeEventListener("click", handleClickOutside);
    }, []);

    const handleSearchSubmit = (e) => {
        e?.preventDefault();
        setDebouncedSearch(search);
        setCurrentPage(1);
    };

    const handleResetFilters = () => {
        setSearch("");
        setDebouncedSearch("");
        setStatusFilter("all");
        setStageFilter("all");
        setDepartmentFilter("all");
        setCurrentPage(1);
    };

    const handleMenuToggle = (e, appId) => {
        e.stopPropagation();
        if (openMenuId === appId) {
            setOpenMenuId(null);
            return;
        }

        const rect = e.currentTarget.getBoundingClientRect();
        setActionMenuPosition({
            top: rect.bottom + 6,
            left: Math.max(10, rect.right - 185),
        });
        setOpenMenuId(appId);
    };

    const handleViewDetails = (app) => {
        setOpenMenuId(null);
        navigateTo(`/company/hiring-process/applications/${app.id}`);
    };

    const handleEdit = (app) => {
        setOpenMenuId(null);
        navigateTo(`/company/hiring-process/applications/${app.id}/edit`);
    };

    const handleQuickStatusChange = async (app, newStatus, newStage = null) => {
        setOpenMenuId(null);
        const actionLabel = newStatus.charAt(0).toUpperCase() + newStatus.slice(1);

        const confirmed = await sweetAlert.confirm(
            `Mark as ${actionLabel}?`,
            `Are you sure you want to change candidate "${app.full_name}" to "${newStatus}"?`,
            `Yes, Mark ${actionLabel}`
        );

        if (!confirmed) return;

        try {
            const payload = { status: newStatus };
            if (newStage) payload.stage = newStage;

            const response = await api.patch(
                `/company/hiring-process/applications-status/${app.id}`,
                payload,
                { headers: getCompanyHeaders() }
            );

            if (response.data?.success) {
                sweetAlert.success(`Candidate marked as ${newStatus}.`);
                loadApplications(currentPage);
            } else {
                sweetAlert.error(response.data?.message || "Failed to update status.");
            }
        } catch (error) {
            console.error("Status update error:", error);
            sweetAlert.error("Failed to update candidate status.");
        }
    };

    const handleDelete = async (app) => {
        setOpenMenuId(null);
        const confirmed = await sweetAlert.confirm(
            "Delete Application?",
            `Are you sure you want to delete application "${app.application_code}" for candidate "${app.full_name}"? This action cannot be undone.`,
            "Yes, Delete"
        );

        if (!confirmed) return;

        try {
            const response = await api.delete(
                `/company/hiring-process/applications-destroy/${app.id}`,
                { headers: getCompanyHeaders() }
            );

            if (response.data?.success) {
                await sweetAlert.success("Job application deleted successfully.");
                loadApplications(currentPage);
            } else {
                sweetAlert.error(response.data?.message || "Unable to delete application.");
            }
        } catch (error) {
            console.error("Delete application error:", error);
            sweetAlert.error("Failed to delete application.");
        }
    };

    const handleAutoSchedule = async (app) => {
        setOpenMenuId(null);
        if (!app) return;
        if (hasScheduledRoundOne(app)) {
            sweetAlert.info(
                "Round 1 is already scheduled. The Schedule Interview action is disabled until that round is completed or expires.",
                { title: "Round 1 Already Scheduled" }
            );
            return;
        }

        if (!app.designation_id && !app.designation) {
            sweetAlert.warning(
                `Cannot schedule interview: Candidate "${app.first_name} ${app.last_name || ""}" has no Designation assigned. Please edit the application and assign a designation first.`
            );
            return;
        }

        const now = new Date();
        const formattedNow = now.toLocaleString("en-GB", {
            day: "2-digit",
            month: "short",
            year: "numeric",
            hour: "2-digit",
            minute: "2-digit",
        });
        const deadline = new Date(now.getTime() + 48 * 60 * 60 * 1000).toLocaleString("en-GB", {
            day: "2-digit",
            month: "short",
            year: "numeric",
            hour: "2-digit",
            minute: "2-digit",
        });
        const confirmed = await sweetAlert.confirm(
            `Schedule Round 1 for candidate "${app.full_name || app.first_name}"?\n\nScheduled at: ${formattedNow}\nEvaluation deadline: ${deadline}\n\nThe 48-hour deadline will automatically disable this round. Round 1 does not send an email to the candidate or interviewer.`,
            {
                title: "Auto-Schedule Round 1",
                confirmText: "Yes, Schedule Round 1",
            }
        );
        if (!confirmed) return;

        try {
            const response = await api.post(
                `/company/hiring-process/interviews/auto-schedule/${app.id}`,
                {},
                { headers: getCompanyHeaders() }
            );

            if (response.data?.success) {
                sweetAlert.success(
                    response.data.message || "Round 1 interview scheduled successfully!"
                );
                loadApplications(currentPage);
            } else {
                sweetAlert.error(response.data?.message || "Failed to schedule interview.");
            }
        } catch (err) {
            console.error("Auto-schedule error:", err);
            const errMsg =
                err.response?.data?.message ||
                err.response?.data?.errors?.designation?.[0] ||
                err.response?.data?.errors?.round?.[0] ||
                "Failed to schedule interview.";

            if (errMsg.toLowerCase().includes("round 1") && errMsg.toLowerCase().includes("technical")) {
                const proceedTech = await sweetAlert.confirm(
                    "Round 1 Already Passed",
                    `${errMsg}\n\nWould you like to schedule Round 2 (Technical Round) now?`,
                    "Schedule Round 2"
                );
                if (proceedTech) {
                    navigateTo(`/company/hiring-process/interviews/schedule?application_id=${app.id}&round_type=technical`);
                }
            } else {
                sweetAlert.error(errMsg);
            }
        }
    };

    const openMenuApp =
        openMenuId !== null
            ? applications.find((item) => item.id === openMenuId) || null
            : null;

    // Helper for status badge style
    const getStatusPillClass = (status) => {
        switch (status) {
            case "shortlisted":
                return "status-shortlisted";
            case "interview":
                return "status-interview";
            case "hired":
                return "status-hired";
            case "rejected":
                return "status-rejected";
            case "screening":
                return "status-screening";
            case "submitted":
            default:
                return "status-submitted";
        }
    };

    return (
        <div className="applications-page">
            {/* Page Header */}
            <div className="applications-page-header">
                <div className="applications-breadcrumb">
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/dashboard")}
                        className="applications-breadcrumb-home"
                        aria-label="Dashboard"
                    >
                        <Building2 size={15} />
                    </button>
                    <span>/</span>
                    <span className="applications-breadcrumb-parent">
                        Hiring Process
                    </span>
                    <span>/</span>
                    <span className="applications-breadcrumb-current">
                        Applications
                    </span>
                </div>

                <div className="applications-header-row">
                    <div className="applications-title-section">
                        <div className="applications-title-icon">
                            <UserCheck size={28} strokeWidth={2} />
                        </div>
                        <div>
                            <h1>Job Applications</h1>
                            <p>
                                Manage candidate submissions, screen talent, and guide applicants through the hiring pipeline.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        className="applications-add-button"
                        onClick={() =>
                            navigateTo("/company/hiring-process/applications/create")
                        }
                    >
                        <Plus size={18} strokeWidth={2.5} />
                        <span>New Application</span>
                    </button>
                </div>
            </div>

            {/* Metric Summary Cards */}
            <div className="applications-stats-grid">
                <div className="applications-stat-card stat-total">
                    <div className="stat-card-icon">
                        <FileText size={22} />
                    </div>
                    <div className="stat-card-content">
                        <span className="stat-card-number">{stats.total}</span>
                        <span className="stat-card-label">Total Applications</span>
                    </div>
                    <span className="stat-card-badge">All</span>
                </div>

                <div className="applications-stat-card stat-shortlisted">
                    <div className="stat-card-icon">
                        <CheckCircle2 size={22} />
                    </div>
                    <div className="stat-card-content">
                        <span className="stat-card-number">{stats.shortlisted}</span>
                        <span className="stat-card-label">Shortlisted</span>
                    </div>
                    <span className="stat-card-badge success">Qualified</span>
                </div>

                <div className="applications-stat-card stat-interview">
                    <div className="stat-card-icon">
                        <Calendar size={22} />
                    </div>
                    <div className="stat-card-content">
                        <span className="stat-card-number">{stats.interview}</span>
                        <span className="stat-card-label">In Interview</span>
                    </div>
                    <span className="stat-card-badge info">Active</span>
                </div>

                <div className="applications-stat-card stat-screening">
                    <div className="stat-card-icon">
                        <Clock size={22} />
                    </div>
                    <div className="stat-card-content">
                        <span className="stat-card-number">{stats.screening}</span>
                        <span className="stat-card-label">Screening / New</span>
                    </div>
                    <span className="stat-card-badge warning">Pending</span>
                </div>

                <div className="applications-stat-card stat-hired">
                    <div className="stat-card-icon">
                        <Award size={22} />
                    </div>
                    <div className="stat-card-content">
                        <span className="stat-card-number">{stats.hired}</span>
                        <span className="stat-card-label">Hired Candidates</span>
                    </div>
                    <span className="stat-card-badge hired">Completed</span>
                </div>
            </div>

            {/* Main Listing Container */}
            <div className="applications-main-container">
                {/* Filter Bar */}
                <form
                    className="applications-filter-bar"
                    onSubmit={handleSearchSubmit}
                >
                    <div className="applications-search-wrapper">
                        <Search size={16} />
                        <input
                            type="text"
                            placeholder="Search by code, candidate name, email, phone, location..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                        {search && (
                            <button
                                type="button"
                                className="search-clear-btn"
                                onClick={() => setSearch("")}
                            >
                                <X size={14} />
                            </button>
                        )}
                    </div>

                    <div className="applications-filter-controls">
                        {/* Status Filter */}
                        <div className="applications-select-wrapper">
                            <select
                                value={statusFilter}
                                onChange={(e) => {
                                    setStatusFilter(e.target.value);
                                    setCurrentPage(1);
                                }}
                            >
                                <option value="all">All Statuses</option>
                                <option value="submitted">Submitted</option>
                                <option value="screening">Screening</option>
                                <option value="shortlisted">Shortlisted</option>
                                <option value="interview">Interview</option>
                                <option value="hired">Hired</option>
                                <option value="rejected">Rejected</option>
                            </select>
                            <ChevronDown size={15} />
                        </div>

                        {/* Stage Filter */}
                        <div className="applications-select-wrapper">
                            <select
                                value={stageFilter}
                                onChange={(e) => {
                                    setStageFilter(e.target.value);
                                    setCurrentPage(1);
                                }}
                            >
                                <option value="all">All Stages</option>
                                <option value="screening">Screening</option>
                                <option value="interview">Interview</option>
                                <option value="offer">Offer</option>
                                <option value="hired">Hired</option>
                                <option value="rejected">Rejected</option>
                            </select>
                            <ChevronDown size={15} />
                        </div>

                        {/* Department Filter */}
                        {departments.length > 0 && (
                            <div className="applications-select-wrapper">
                                <select
                                    value={departmentFilter}
                                    onChange={(e) => {
                                        setDepartmentFilter(e.target.value);
                                        setCurrentPage(1);
                                    }}
                                >
                                    <option value="all">All Departments</option>
                                    {departments.map((dept) => (
                                        <option key={dept.id} value={dept.id}>
                                            {dept.name}
                                        </option>
                                    ))}
                                </select>
                                <ChevronDown size={15} />
                            </div>
                        )}

                        {(search || statusFilter !== "all" || stageFilter !== "all" || departmentFilter !== "all") && (
                            <button
                                type="button"
                                className="applications-reset-button"
                                onClick={handleResetFilters}
                            >
                                <RotateCcw size={14} />
                                <span>Reset</span>
                            </button>
                        )}
                    </div>
                </form>

                {/* Table Container */}
                <div className="applications-table-container">
                    <table className="applications-table">
                        <thead>
                            <tr>
                                <th>Code & Candidate</th>
                                <th>Contact & Location</th>
                                <th>Department & Role</th>
                                <th>Experience & CTC</th>
                                <th>Stage & Status</th>
                                <th>Applied Date</th>
                                <th style={{ textAlign: "right" }}>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {isLoading ? (
                                <tr>
                                    <td colSpan={7}>
                                        <div className="applications-loading-state">
                                            <Loader2
                                                size={30}
                                                className="app-spinner"
                                                style={{ color: "#2563eb", marginBottom: "10px" }}
                                            />
                                            <p>Loading job applications...</p>
                                        </div>
                                    </td>
                                </tr>
                            ) : applications.length === 0 ? (
                                <tr>
                                    <td colSpan={7}>
                                        <div className="applications-empty-state">
                                            <div className="applications-empty-icon">
                                                <UserCheck size={36} />
                                            </div>
                                            <h3>No job applications found</h3>
                                            <p>
                                                {search || statusFilter !== "all" || stageFilter !== "all" || departmentFilter !== "all"
                                                    ? "No applications matched your active filter criteria."
                                                    : "Candidates applying through your career portal or added manually will appear here."}
                                            </p>
                                            {(search || statusFilter !== "all" || stageFilter !== "all" || departmentFilter !== "all") ? (
                                                <button
                                                    type="button"
                                                    className="applications-empty-button"
                                                    onClick={handleResetFilters}
                                                >
                                                    <RotateCcw size={15} />
                                                    <span>Clear Filters</span>
                                                </button>
                                            ) : (
                                                <button
                                                    type="button"
                                                    className="applications-empty-button primary"
                                                    onClick={() =>
                                                        navigateTo("/company/hiring-process/applications/create")
                                                    }
                                                >
                                                    <Plus size={16} />
                                                    <span>Create First Application</span>
                                                </button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ) : (
                                applications.map((app) => (
                                    <tr key={app.id}>
                                        {/* Code & Candidate Name */}
                                        <td>
                                            <div className="candidate-cell">
                                                <span className="app-code-pill">
                                                    <Tag size={11} />
                                                    {app.application_code}
                                                </span>
                                                <span className="candidate-name" onClick={() => handleViewDetails(app)}>
                                                    {app.full_name || "Unnamed Candidate"}
                                                </span>
                                                {app.highest_qualification && (
                                                    <span className="candidate-qualification">
                                                        <GraduationCap size={12} />
                                                        {app.highest_qualification}
                                                    </span>
                                                )}
                                            </div>
                                        </td>

                                        {/* Contact & Location */}
                                        <td>
                                            <div className="contact-cell">
                                                <span className="contact-item">
                                                    <Mail size={12} />
                                                    <span className="text-truncate">{app.email}</span>
                                                </span>
                                                <span className="contact-item">
                                                    <Phone size={12} />
                                                    <span>{app.phone}</span>
                                                </span>
                                                {app.current_location && (
                                                    <span className="contact-item location">
                                                        <MapPin size={12} />
                                                        <span>{app.current_location}</span>
                                                    </span>
                                                )}
                                            </div>
                                        </td>

                                        {/* Department & Role */}
                                        <td>
                                            <div className="role-cell">
                                                <span className="dept-tag">
                                                    <FolderTree size={12} />
                                                    {app.department ? app.department.name : "Not Assigned"}
                                                </span>
                                                {app.designation && (
                                                    <span className="designation-text">
                                                        <Briefcase size={11} />
                                                        {app.designation.name}
                                                    </span>
                                                )}
                                                {app.branch && (
                                                    <span className="branch-subtext">
                                                        <GitBranch size={11} />
                                                        {app.branch.name}
                                                    </span>
                                                )}
                                            </div>
                                        </td>

                                        {/* Experience & CTC */}
                                        <td>
                                            <div className="exp-cell">
                                                <span className="exp-val">
                                                    <strong>
                                                        {app.total_experience_years !== null && app.total_experience_years !== undefined
                                                            ? `${Number(app.total_experience_years).toFixed(1)} yrs`
                                                            : "Fresher"}
                                                    </strong>
                                                </span>
                                                {app.expected_ctc && (
                                                    <span className="ctc-val">
                                                        Exp: {formatCTC(app.expected_ctc)}
                                                    </span>
                                                )}
                                            </div>
                                        </td>

                                        {/* Stage & Status */}
                                        <td>
                                            <div className="status-cell">
                                                <span className={`status-pill ${getStatusPillClass(app.application_status)}`}>
                                                    <span className="status-dot" />
                                                    <span style={{ textTransform: "capitalize" }}>
                                                        {app.application_status}
                                                    </span>
                                                </span>
                                                <span className="stage-badge">
                                                    Stage: <strong style={{ textTransform: "capitalize" }}>{app.current_stage || "Screening"}</strong>
                                                </span>
                                            </div>
                                        </td>

                                        {/* Applied Date */}
                                        <td>
                                            <div className="date-cell">
                                                <span>{formatDate(app.submitted_at || app.created_at)}</span>
                                            </div>
                                        </td>

                                        {/* Actions */}
                                        <td style={{ textAlign: "right" }}>
                                            <div className="action-buttons-inline">
                                                {app.resume_path && (
                                                    <a
                                                        href={app.resume_path.match(/\/storage\/resumes\/[^?#\s]+/i)?.[0] || app.resume_path}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="action-icon-btn resume"
                                                        title="View Resume Document"
                                                    >
                                                        <FileText size={15} />
                                                    </a>
                                                )}

                                                <button
                                                    type="button"
                                                    className="action-icon-btn view"
                                                    title="View Details"
                                                    onClick={() => handleViewDetails(app)}
                                                >
                                                    <Eye size={15} />
                                                </button>

                                                <button
                                                    type="button"
                                                    className="action-icon-btn edit"
                                                    title="Edit Application"
                                                    onClick={() => handleEdit(app)}
                                                >
                                                    <Pencil size={15} />
                                                </button>

                                                <button
                                                    type="button"
                                                    className={`action-icon-btn more ${openMenuId === app.id ? "active" : ""}`}
                                                    title="More Actions"
                                                    onClick={(e) => handleMenuToggle(e, app.id)}
                                                >
                                                    <MoreVertical size={15} />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Pagination */}
                {!isLoading && pagination.total > 0 && (
                    <div className="applications-pagination">
                        <div className="pagination-info">
                            Showing{" "}
                            <strong>
                                {(pagination.current_page - 1) * pagination.per_page + 1}
                            </strong>{" "}
                            to{" "}
                            <strong>
                                {Math.min(
                                    pagination.current_page * pagination.per_page,
                                    pagination.total
                                )}
                            </strong>{" "}
                            of <strong>{pagination.total}</strong> applications
                        </div>

                        {pagination.last_page > 1 && (
                            <div className="pagination-controls">
                                <button
                                    type="button"
                                    className="page-btn prev"
                                    disabled={pagination.current_page <= 1}
                                    onClick={() => setCurrentPage((p) => Math.max(1, p - 1))}
                                >
                                    <ChevronLeft size={16} />
                                    <span>Prev</span>
                                </button>

                                {Array.from({ length: pagination.last_page }, (_, i) => i + 1)
                                    .filter((p) => {
                                        return (
                                            p === 1 ||
                                            p === pagination.last_page ||
                                            Math.abs(p - pagination.current_page) <= 1
                                        );
                                    })
                                    .map((p, idx, arr) => {
                                        const prevPage = arr[idx - 1];
                                        return (
                                            <React.Fragment key={p}>
                                                {prevPage && p - prevPage > 1 && (
                                                    <span className="page-ellipsis">...</span>
                                                )}
                                                <button
                                                    type="button"
                                                    className={`page-num ${p === pagination.current_page ? "active" : ""}`}
                                                    onClick={() => setCurrentPage(p)}
                                                >
                                                    {p}
                                                </button>
                                            </React.Fragment>
                                        );
                                    })}

                                <button
                                    type="button"
                                    className="page-btn next"
                                    disabled={pagination.current_page >= pagination.last_page}
                                    onClick={() =>
                                        setCurrentPage((p) =>
                                            Math.min(pagination.last_page, p + 1)
                                        )
                                    }
                                >
                                    <span>Next</span>
                                    <ChevronRight size={16} />
                                </button>
                            </div>
                        )}
                    </div>
                )}
            </div>

            {/* Floating Action Menu */}
            {openMenuId !== null && openMenuApp && (
                <div
                    ref={actionMenuRef}
                    className="applications-action-menu"
                    style={{
                        position: "fixed",
                        top: `${actionMenuPosition.top}px`,
                        left: `${actionMenuPosition.left}px`,
                        zIndex: 9999,
                    }}
                >
                    <button
                        type="button"
                        className="menu-item"
                        onClick={() => handleViewDetails(openMenuApp)}
                    >
                        <Eye size={14} />
                        <span>View Details</span>
                    </button>

                    <button
                        type="button"
                        className="menu-item"
                        onClick={() => handleEdit(openMenuApp)}
                    >
                        <Pencil size={14} />
                        <span>Edit Candidate</span>
                    </button>

                    {openMenuApp.resume_path && (
                        <a
                            href={openMenuApp.resume_path.match(/\/storage\/resumes\/[^?#\s]+/i)?.[0] || openMenuApp.resume_path}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="menu-item"
                        >
                            <FileText size={14} color="#1267e8" />
                            <span>View Resume</span>
                        </a>
                    )}

                    {Boolean(openMenuApp.additional_document_path || openMenuApp.documents?.some((d) => d.document_type === "additional")) && (
                        <a
                            href={
                                openMenuApp.additional_document_path ||
                                openMenuApp.documents?.find((d) => d.document_type === "additional")?.file_path
                            }
                            target="_blank"
                            rel="noopener noreferrer"
                            className="menu-item"
                        >
                            <FileText size={14} color="#10b981" />
                            <span>View Additional Doc</span>
                        </a>
                    )}

                    <div className="menu-divider" />

                    {openMenuApp.application_status !== "shortlisted" && (
                        <button
                            type="button"
                            className="menu-item"
                            onClick={() => handleQuickStatusChange(openMenuApp, "shortlisted", "interview")}
                        >
                            <CheckCircle2 size={14} color="#10b981" />
                            <span>Mark Shortlisted</span>
                        </button>
                    )}

                    <button
                        type="button"
                        className="menu-item"
                        onClick={() => handleAutoSchedule(openMenuApp)}
                        disabled={
                            (!openMenuApp?.designation_id && !openMenuApp?.designation)
                            || hasScheduledRoundOne(openMenuApp)
                        }
                        title={
                            hasScheduledRoundOne(openMenuApp)
                                ? "Round 1 is already scheduled"
                                : (!openMenuApp?.designation_id && !openMenuApp?.designation
                                    ? "Assign Designation in application first"
                                    : "Auto-Schedule Round 1 (Written Assessment)")
                        }
                        style={
                            ((!openMenuApp?.designation_id && !openMenuApp?.designation)
                                || hasScheduledRoundOne(openMenuApp))
                                ? { opacity: 0.5, cursor: "not-allowed" }
                                : {}
                        }
                    >
                        <Calendar size={14} color="#8b5cf6" />
                        <span>Schedule Interview</span>
                    </button>

                    {openMenuApp.application_status !== "hired" && (
                        <button
                            type="button"
                            className="menu-item"
                            onClick={() => handleQuickStatusChange(openMenuApp, "hired", "hired")}
                        >
                            <Award size={14} color="#059669" />
                            <span>Mark as Hired</span>
                        </button>
                    )}

                    {openMenuApp.application_status !== "rejected" && (
                        <button
                            type="button"
                            className="menu-item"
                            onClick={() => handleQuickStatusChange(openMenuApp, "rejected", "rejected")}
                        >
                            <Ban size={14} color="#ef4444" />
                            <span>Mark as Rejected</span>
                        </button>
                    )}

                    <div className="menu-divider" />

                    <button
                        type="button"
                        className="menu-item delete"
                        onClick={() => handleDelete(openMenuApp)}
                    >
                        <Trash2 size={14} />
                        <span>Delete Application</span>
                    </button>
                </div>
            )}
        </div>
    );
}
