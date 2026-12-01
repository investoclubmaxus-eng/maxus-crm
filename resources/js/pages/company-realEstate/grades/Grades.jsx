import React, { useEffect, useRef, useState } from "react";
import {
    Award,
    Ban,
    Briefcase,
    Building2,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Eye,
    FolderTree,
    Layers,
    Loader2,
    MoreVertical,
    Pencil,
    Plus,
    RotateCcw,
    Search,
    Tag,
    Trash2,
} from "lucide-react";

import api from "../../../services/api";
import sweetAlert from "../../../utils/sweetAlert";
import "./Grades.css";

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

export default function Grades({ navigateTo, company }) {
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

    const [grades, setGrades] = useState([]);
    const [departments, setDepartments] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [search, setSearch] = useState("");
    const [debouncedSearch, setDebouncedSearch] = useState("");
    const [statusFilter, setStatusFilter] = useState("all");
    const [departmentFilter, setDepartmentFilter] = useState("all");
    const [currentPage, setCurrentPage] = useState(1);
    const [stats, setStats] = useState({
        total: 0,
        active: 0,
        inactive: 0,
    });
    const [pagination, setPagination] = useState({
        current_page: 1,
        last_page: 1,
        total: 0,
    });
    const [isUpdatingStatusId, setIsUpdatingStatusId] = useState(null);

    // Floating action dropdown menu state
    const [openMenuId, setOpenMenuId] = useState(null);
    const [actionMenuPosition, setActionMenuPosition] = useState({
        top: 0,
        left: 0,
    });
    const actionMenuRef = useRef(null);

    // Live search debounce (300ms)
    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedSearch(search);
            setCurrentPage(1);
        }, 300);

        return () => clearTimeout(timer);
    }, [search]);

    // Load available departments for filtering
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
                console.warn("Unable to load departments filter list:", err);
            }
        };

        fetchDepartments();
        return () => {
            isMounted = false;
        };
    }, [activeCompany?.id]);

    // Load Grades list
    const loadGrades = async (page = 1, searchQuery = "", status = statusFilter, departmentId = departmentFilter) => {
        setIsLoading(true);
        try {
            const params = {
                page,
                per_page: PAGE_SIZE,
            };

            if (searchQuery.trim()) {
                params.search = searchQuery.trim();
            }

            if (status !== "all") {
                params.status = status;
            }

            if (departmentId !== "all") {
                params.department_id = departmentId;
            }

            const response = await api.get("/company/grades", {
                params,
                headers: getCompanyHeaders(),
            });

            if (response.data?.success) {
                setGrades(response.data.data || []);
                if (response.data.stats) {
                    setStats(response.data.stats);
                }
                if (response.data.pagination) {
                    setPagination(response.data.pagination);
                }
            } else {
                sweetAlert.error("Failed to load grades.");
            }
        } catch (error) {
            console.error("Grades load error:", error);
            sweetAlert.error("Failed to load grades.");
        } finally {
            setIsLoading(false);
        }
    };

    useEffect(() => {
        loadGrades(currentPage, debouncedSearch, statusFilter, departmentFilter);
    }, [currentPage, statusFilter, departmentFilter, debouncedSearch, activeCompany?.id]);

    // Close floating action menu on click outside
    useEffect(() => {
        const handleClickOutside = (e) => {
            if (actionMenuRef.current && !actionMenuRef.current.contains(e.target)) {
                setOpenMenuId(null);
            }
        };

        document.addEventListener("click", handleClickOutside);
        return () => document.removeEventListener("click", handleClickOutside);
    }, []);

    // Close menu on scroll or resize
    useEffect(() => {
        const handleScroll = () => {
            if (openMenuId !== null) setOpenMenuId(null);
        };
        window.addEventListener("scroll", handleScroll, true);
        window.addEventListener("resize", handleScroll);
        return () => {
            window.removeEventListener("scroll", handleScroll, true);
            window.removeEventListener("resize", handleScroll);
        };
    }, [openMenuId]);

    // Toggle menu
    const handleToggleMenu = (e, gradeId) => {
        e.stopPropagation();
        if (openMenuId === gradeId) {
            setOpenMenuId(null);
            return;
        }

        const rect = e.currentTarget.getBoundingClientRect();
        setActionMenuPosition({
            top: rect.bottom + 6,
            left: Math.max(10, rect.right - 175),
        });
        setOpenMenuId(gradeId);
    };

    // Reset filters
    const handleResetFilters = () => {
        setSearch("");
        setDebouncedSearch("");
        setStatusFilter("all");
        setDepartmentFilter("all");
        setCurrentPage(1);
    };

    // Toggle Grade Status (Active / Inactive)
    const handleToggleStatus = async (grade) => {
        const nextStatus = grade.status === "active" ? "inactive" : "active";
        const actionLabel = nextStatus === "active" ? "activate" : "deactivate";

        const confirmed = await sweetAlert.confirm(
            `Set Grade ${nextStatus === "active" ? "Active" : "Inactive"}?`,
            `Are you sure you want to ${actionLabel} "${grade.name}" (${grade.grade_code})?`,
            nextStatus === "active" ? "Yes, Set Active" : "Yes, Set Inactive"
        );

        if (!confirmed) return;

        setIsUpdatingStatusId(grade.id);
        try {
            const response = await api.patch(
                `/company/grades-status/${grade.id}`,
                { status: nextStatus },
                { headers: getCompanyHeaders() }
            );

            if (response.data?.success) {
                sweetAlert.success(`Grade is now ${nextStatus}.`);
                setGrades((prev) =>
                    prev.map((g) => (g.id === grade.id ? { ...g, status: nextStatus } : g))
                );
                setStats((prev) => ({
                    ...prev,
                    active: nextStatus === "active" ? prev.active + 1 : prev.active - 1,
                    inactive: nextStatus === "inactive" ? prev.inactive + 1 : prev.inactive - 1,
                }));
            } else {
                sweetAlert.error(response.data?.message || "Failed to update status.");
            }
        } catch (error) {
            console.error("Status update error:", error);
            sweetAlert.error("Failed to update status.");
        } finally {
            setIsUpdatingStatusId(null);
            setOpenMenuId(null);
        }
    };

    // Delete Grade
    const handleDeleteGrade = async (grade) => {
        const confirmed = await sweetAlert.confirm(
            "Delete Grade?",
            `Are you sure you want to delete "${grade.name}" (${grade.grade_code})? Any mapped designations will be unlinked.`,
            "Yes, Delete Grade"
        );

        if (!confirmed) return;

        try {
            const response = await api.delete(`/company/grades-destroy/${grade.id}`, {
                headers: getCompanyHeaders(),
            });

            if (response.data?.success) {
                sweetAlert.success("Grade deleted successfully.");
                setOpenMenuId(null);
                loadGrades(currentPage, debouncedSearch, statusFilter, departmentFilter);
            } else {
                sweetAlert.error(response.data?.message || "Failed to delete grade.");
            }
        } catch (error) {
            console.error("Delete grade error:", error);
            sweetAlert.error(error.response?.data?.message || "Failed to delete grade.");
        }
    };

    const hasActiveFilters = Boolean(search) || statusFilter !== "all" || departmentFilter !== "all";
    const openMenuGrade = grades.find((g) => g.id === openMenuId);

    // Total mapped designations in view
    const totalAssignedDesignations = grades.reduce(
        (sum, g) => sum + (g.designations_count || g.designations?.length || 0),
        0
    );

    return (
        <div className="grades-page">
            {/* Header */}
            <div className="grades-page-header">
                <div className="grades-breadcrumb">
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/dashboard")}
                        className="grades-breadcrumb-home"
                        aria-label="Dashboard"
                    >
                        <Building2 size={15} />
                    </button>
                    <span>/</span>
                    <span className="grades-breadcrumb-current">Grades</span>
                </div>

                <div className="grades-header-row">
                    <div className="grades-title-section">
                        <div className="grades-title-icon">
                            <Award size={26} strokeWidth={2} />
                        </div>
                        <div>
                            <h1>Job Grades & Levels</h1>
                            <p>
                                Define corporate grade bands, career levels, and map multiple designations department-wise.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        className="grades-add-button"
                        onClick={() => navigateTo("/company/grades/create")}
                    >
                        <Plus size={16} />
                        <span>Add New Grade</span>
                    </button>
                </div>
            </div>

            {/* Stats Cards */}
            <div className="grades-stats-grid">
                <div className="grades-stat-card">
                    <div className="grades-stat-icon-wrapper primary">
                        <Award size={22} />
                    </div>
                    <div className="grades-stat-info">
                        <div className="grades-stat-label">Total Grades</div>
                        <div className="grades-stat-value">{stats.total}</div>
                    </div>
                </div>

                <div className="grades-stat-card">
                    <div className="grades-stat-icon-wrapper success">
                        <CheckCircle2 size={22} />
                    </div>
                    <div className="grades-stat-info">
                        <div className="grades-stat-label">Active Grades</div>
                        <div className="grades-stat-value">{stats.active}</div>
                    </div>
                </div>

                <div className="grades-stat-card">
                    <div className="grades-stat-icon-wrapper warning">
                        <Ban size={22} />
                    </div>
                    <div className="grades-stat-info">
                        <div className="grades-stat-label">Inactive Grades</div>
                        <div className="grades-stat-value">{stats.inactive}</div>
                    </div>
                </div>

                <div className="grades-stat-card">
                    <div className="grades-stat-icon-wrapper purple">
                        <Briefcase size={22} />
                    </div>
                    <div className="grades-stat-info">
                        <div className="grades-stat-label">Mapped Designations</div>
                        <div className="grades-stat-value">{totalAssignedDesignations}</div>
                    </div>
                </div>
            </div>

            {/* Main Card */}
            <div className="grades-card">
                {/* Toolbar */}
                <div className="grades-toolbar">
                    <div className="grades-search-wrapper">
                        <Search size={16} className="grades-search-icon" />
                        <input
                            type="text"
                            className="grades-search-input"
                            placeholder="Search by grade name, code, designation..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </div>

                    <div className="grades-filters">
                        {/* Status Filter */}
                        <div className="grades-filter-select-wrapper">
                            <select
                                className="grades-filter-select"
                                value={statusFilter}
                                onChange={(e) => {
                                    setStatusFilter(e.target.value);
                                    setCurrentPage(1);
                                }}
                            >
                                <option value="all">All Status</option>
                                <option value="active">Active Only</option>
                                <option value="inactive">Inactive Only</option>
                            </select>
                            <ChevronDown size={14} className="grades-filter-select-chevron" />
                        </div>

                        {/* Department Filter */}
                        <div className="grades-filter-select-wrapper">
                            <select
                                className="grades-filter-select"
                                value={departmentFilter}
                                onChange={(e) => {
                                    setDepartmentFilter(e.target.value);
                                    setCurrentPage(1);
                                }}
                            >
                                <option value="all">All Departments</option>
                                {departments.map((dept) => (
                                    <option key={dept.id} value={dept.id}>
                                        {dept.name} ({dept.department_code})
                                    </option>
                                ))}
                            </select>
                            <ChevronDown size={14} className="grades-filter-select-chevron" />
                        </div>

                        {/* Reset Filters */}
                        {hasActiveFilters && (
                            <button
                                type="button"
                                className="grades-reset-btn"
                                onClick={handleResetFilters}
                                title="Reset all filters"
                            >
                                <RotateCcw size={13} />
                                <span>Reset</span>
                            </button>
                        )}
                    </div>
                </div>

                {/* Table */}
                <div className="grades-table-responsive">
                    <table className="grades-table">
                        <thead>
                            <tr>
                                <th style={{ width: "120px" }}>Grade Code</th>
                                <th>Grade Name</th>
                                <th>Department</th>
                                <th>Assigned Designations</th>
                                <th style={{ width: "110px" }}>Status</th>
                                <th style={{ width: "120px" }}>Created Date</th>
                                <th style={{ width: "120px", textAlign: "right" }}>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {isLoading ? (
                                <tr>
                                    <td colSpan={7}>
                                        <div className="grades-loading-state">
                                            <Loader2 size={32} className="grades-spinner" style={{ margin: "0 auto 10px", color: "#1267e8" }} />
                                            <p style={{ margin: 0 }}>Loading grades...</p>
                                        </div>
                                    </td>
                                </tr>
                            ) : grades.length === 0 ? (
                                <tr>
                                    <td colSpan={7}>
                                        <div className="grades-empty-state">
                                            <div className="grades-empty-icon">
                                                <Award size={28} />
                                            </div>
                                            <h3>No Grades Found</h3>
                                            <p>
                                                {hasActiveFilters
                                                    ? "No grades match your search or filter criteria. Try resetting filters."
                                                    : "Create your first corporate grade to group designations into career bands."}
                                            </p>
                                            {hasActiveFilters ? (
                                                <button
                                                    type="button"
                                                    className="grades-reset-btn"
                                                    onClick={handleResetFilters}
                                                    style={{ margin: "0 auto" }}
                                                >
                                                    <RotateCcw size={13} />
                                                    <span>Clear Filters</span>
                                                </button>
                                            ) : (
                                                <button
                                                    type="button"
                                                    className="grades-add-button"
                                                    onClick={() => navigateTo("/company/grades/create")}
                                                    style={{ margin: "0 auto" }}
                                                >
                                                    <Plus size={15} />
                                                    <span>Create First Grade</span>
                                                </button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ) : (
                                grades.map((grade) => {
                                    const assignedList = grade.designations || [];
                                    const visibleList = assignedList.slice(0, 3);
                                    const extraCount = assignedList.length - 3;

                                    return (
                                        <tr key={grade.id}>
                                            {/* Code */}
                                            <td>
                                                <span className="grade-code-badge">
                                                    <Tag size={11} />
                                                    {grade.grade_code}
                                                </span>
                                            </td>

                                            {/* Name & Slug */}
                                            <td>
                                                <div className="grade-name-cell">
                                                    <span className="grade-primary-name">{grade.name}</span>
                                                    <span className="grade-slug-text">/{grade.slug}</span>
                                                </div>
                                            </td>

                                            {/* Department */}
                                            <td>
                                                {grade.department ? (
                                                    <span style={{ display: "inline-flex", alignItems: "center", gap: 5 }}>
                                                        <FolderTree size={13} color="#64748b" />
                                                        {grade.department.name}
                                                    </span>
                                                ) : (
                                                    <span style={{ color: "#94a3b8", fontSize: "12px" }}>— Cross-Department —</span>
                                                )}
                                            </td>

                                            {/* Assigned Designations */}
                                            <td>
                                                {assignedList.length > 0 ? (
                                                    <div className="grade-designations-chips">
                                                        {visibleList.map((desig) => (
                                                            <span
                                                                key={desig.id}
                                                                className="grade-desig-chip"
                                                                title={`${desig.name} (${desig.designation_code})`}
                                                            >
                                                                <Briefcase size={10} color="#1267e8" />
                                                                {desig.name}
                                                            </span>
                                                        ))}
                                                        {extraCount > 0 && (
                                                            <span
                                                                className="grade-desig-chip more"
                                                                title={assignedList.slice(3).map((d) => d.name).join(", ")}
                                                            >
                                                                +{extraCount} more
                                                            </span>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="grade-no-desigs">No designations assigned</span>
                                                )}
                                            </td>

                                            {/* Status Toggle */}
                                            <td>
                                                <button
                                                    type="button"
                                                    className={`grade-status-badge ${grade.status}`}
                                                    onClick={() => handleToggleStatus(grade)}
                                                    disabled={isUpdatingStatusId === grade.id}
                                                    title={`Click to set ${grade.status === "active" ? "Inactive" : "Active"}`}
                                                >
                                                    {isUpdatingStatusId === grade.id ? (
                                                        <Loader2 size={12} className="grades-spinner" />
                                                    ) : grade.status === "active" ? (
                                                        <CheckCircle2 size={12} />
                                                    ) : (
                                                        <Ban size={12} />
                                                    )}
                                                    <span>{grade.status === "active" ? "Active" : "Inactive"}</span>
                                                </button>
                                            </td>

                                            {/* Created Date */}
                                            <td>{formatDate(grade.created_at)}</td>

                                            {/* Actions */}
                                            <td className="grade-actions-cell" style={{ textAlign: "right" }}>
                                                <button
                                                    type="button"
                                                    className={`grade-action-btn ${openMenuId === grade.id ? "active" : ""}`}
                                                    title="Actions"
                                                    onClick={(e) => handleToggleMenu(e, grade.id)}
                                                    aria-label="Actions"
                                                >
                                                    <MoreVertical size={16} />
                                                </button>
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Pagination */}
                {pagination.total > 0 && (
                    <div className="grades-pagination-bar">
                        <div className="grades-pagination-info">
                            Showing {(pagination.current_page - 1) * pagination.per_page + 1} to{" "}
                            {Math.min(pagination.current_page * pagination.per_page, pagination.total)} of{" "}
                            {pagination.total} grades
                        </div>

                        <div className="grades-pagination-controls">
                            <button
                                type="button"
                                className="grades-page-btn"
                                disabled={currentPage <= 1}
                                onClick={() => setCurrentPage((p) => Math.max(1, p - 1))}
                                aria-label="Previous Page"
                            >
                                <ChevronLeft size={14} />
                            </button>

                            {Array.from({ length: pagination.last_page }, (_, i) => i + 1).map((page) => (
                                <button
                                    key={page}
                                    type="button"
                                    className={`grades-page-btn ${page === currentPage ? "active" : ""}`}
                                    onClick={() => setCurrentPage(page)}
                                >
                                    {page}
                                </button>
                            ))}

                            <button
                                type="button"
                                className="grades-page-btn"
                                disabled={currentPage >= pagination.last_page}
                                onClick={() => setCurrentPage((p) => Math.min(pagination.last_page, p + 1))}
                                aria-label="Next Page"
                            >
                                <ChevronRight size={14} />
                            </button>
                        </div>
                    </div>
                )}
            </div>

            {/* Floating Action Menu */}
            {openMenuId && openMenuGrade && (
                <div
                    ref={actionMenuRef}
                    className="grades-action-menu"
                    style={{
                        top: `${actionMenuPosition.top}px`,
                        left: `${actionMenuPosition.left}px`,
                    }}
                >
                    <button
                        type="button"
                        className="grades-action-menu-item"
                        onClick={() => {
                            setOpenMenuId(null);
                            navigateTo(`/company/grades/${openMenuGrade.id}`);
                        }}
                    >
                        <Eye size={14} />
                        <span>View Details</span>
                    </button>

                    <button
                        type="button"
                        className="grades-action-menu-item"
                        onClick={() => {
                            setOpenMenuId(null);
                            navigateTo(`/company/grades/${openMenuGrade.id}/edit`);
                        }}
                    >
                        <Pencil size={14} />
                        <span>Edit Grade</span>
                    </button>

                    <button
                        type="button"
                        className="grades-action-menu-item"
                        onClick={() => handleToggleStatus(openMenuGrade)}
                    >
                        {openMenuGrade.status === "active" ? (
                            <>
                                <Ban size={14} />
                                <span>Set Inactive</span>
                            </>
                        ) : (
                            <>
                                <CheckCircle2 size={14} />
                                <span>Set Active</span>
                            </>
                        )}
                    </button>

                    <button
                        type="button"
                        className="grades-action-menu-item danger"
                        onClick={() => handleDeleteGrade(openMenuGrade)}
                    >
                        <Trash2 size={14} />
                        <span>Delete Grade</span>
                    </button>
                </div>
            )}
        </div>
    );
}
