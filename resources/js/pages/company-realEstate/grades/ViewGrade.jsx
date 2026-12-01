import React, { useEffect, useMemo, useState } from "react";
import {
    ArrowLeft,
    Award,
    Ban,
    Briefcase,
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    FileText,
    FolderTree,
    Layers,
    Link as LinkIcon,
    Loader2,
    Pencil,
    Shield,
    Tag,
    Trash2,
} from "lucide-react";

import api from "../../../services/api";
import sweetAlert from "../../../utils/sweetAlert";
import "./ViewGrade.css";

const formatDate = (dateString) => {
    if (!dateString) return "N/A";
    try {
        const d = new Date(dateString);
        return d.toLocaleDateString("en-US", {
            year: "numeric",
            month: "short",
            day: "numeric",
            hour: "2-digit",
            minute: "2-digit",
        });
    } catch {
        return dateString;
    }
};

export default function ViewGrade({ navigateTo, gradeId, company }) {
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

    const [grade, setGrade] = useState(null);
    const [isLoading, setIsLoading] = useState(true);
    const [isUpdatingStatus, setIsUpdatingStatus] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const loadGrade = async () => {
        setIsLoading(true);
        try {
            const response = await api.get(
                `/company/grades-show/${gradeId}`,
                { headers: getCompanyHeaders() }
            );
            if (response.data?.success && response.data?.data) {
                setGrade(response.data.data);
            } else {
                sweetAlert.error("Grade details could not be found.");
            }
        } catch (error) {
            console.error("Failed to load grade details:", error);
            sweetAlert.error("Failed to load grade details.");
        } finally {
            setIsLoading(false);
        }
    };

    useEffect(() => {
        if (gradeId) {
            loadGrade();
        }
    }, [gradeId]);

    const handleToggleStatus = async () => {
        if (!grade || isUpdatingStatus) return;

        const nextStatus = grade.status === "active" ? "inactive" : "active";
        const actionLabel = nextStatus === "active" ? "activate" : "deactivate";

        const confirmed = await sweetAlert.confirm(
            `Set Grade ${nextStatus === "active" ? "Active" : "Inactive"}?`,
            `Are you sure you want to ${actionLabel} "${grade.name}" (${grade.grade_code})?`,
            nextStatus === "active" ? "Yes, Set Active" : "Yes, Set Inactive"
        );

        if (!confirmed) return;

        setIsUpdatingStatus(true);
        try {
            const response = await api.patch(
                `/company/grades-status/${grade.id}`,
                { status: nextStatus },
                { headers: getCompanyHeaders() }
            );

            if (response.data?.success) {
                sweetAlert.success(`Grade is now ${nextStatus}.`);
                setGrade((prev) => ({ ...prev, status: nextStatus }));
            } else {
                sweetAlert.error(response.data?.message || "Failed to update status.");
            }
        } catch (error) {
            console.error("Status update error:", error);
            sweetAlert.error("Failed to update status.");
        } finally {
            setIsUpdatingStatus(false);
        }
    };

    const handleDelete = async () => {
        if (!grade || isDeleting) return;

        const confirmed = await sweetAlert.confirm(
            "Delete Grade?",
            `Are you sure you want to permanently delete "${grade.name}" (${grade.grade_code})? Any assigned designations will be detached.`,
            "Yes, Delete Grade"
        );

        if (!confirmed) return;

        setIsDeleting(true);
        try {
            const response = await api.delete(
                `/company/grades-destroy/${grade.id}`,
                { headers: getCompanyHeaders() }
            );

            if (response.data?.success) {
                await sweetAlert.success("Grade deleted successfully.");
                navigateTo("/company/grades");
            } else {
                sweetAlert.error(response.data?.message || "Failed to delete grade.");
            }
        } catch (error) {
            console.error("Delete grade error:", error);
            sweetAlert.error(error.response?.data?.message || "Failed to delete grade.");
        } finally {
            setIsDeleting(false);
        }
    };

    // Group assigned designations department-wise
    const groupedDesignations = useMemo(() => {
        if (!grade?.designations) return [];

        const groups = {};
        grade.designations.forEach((desig) => {
            const deptId = desig.department_id || "unassigned";
            const deptName = desig.department?.name || "General / Unassigned";
            const deptCode = desig.department?.department_code || "GEN";

            if (!groups[deptId]) {
                groups[deptId] = {
                    id: deptId,
                    name: deptName,
                    code: deptCode,
                    items: [],
                };
            }
            groups[deptId].items.push(desig);
        });

        return Object.values(groups);
    }, [grade?.designations]);

    if (isLoading) {
        return (
            <div className="view-grade-page">
                <div className="view-grade-card view-grade-loading">
                    <Loader2
                        size={38}
                        className="grades-spinner"
                        style={{ margin: "0 auto 12px", color: "#1267e8" }}
                    />
                    <p style={{ margin: 0 }}>Loading grade details...</p>
                </div>
            </div>
        );
    }

    if (!grade) {
        return (
            <div className="view-grade-page">
                <div className="view-grade-card view-grade-loading">
                    <p style={{ margin: "0 0 14px", color: "#64748b" }}>Grade not found.</p>
                    <button
                        type="button"
                        className="view-grade-btn back"
                        onClick={() => navigateTo("/company/grades")}
                    >
                        <ArrowLeft size={15} />
                        <span>Return to Grades</span>
                    </button>
                </div>
            </div>
        );
    }

    const assignedCount = grade.designations?.length || 0;

    return (
        <div className="view-grade-page">
            {/* Header */}
            <div className="view-grade-header">
                <div className="view-grade-breadcrumb">
                    <button
                        type="button"
                        className="view-grade-breadcrumb-link"
                        onClick={() => navigateTo("/company/dashboard")}
                    >
                        <Building2 size={14} />
                        <span>Dashboard</span>
                    </button>
                    <span>/</span>
                    <button
                        type="button"
                        className="view-grade-breadcrumb-link"
                        onClick={() => navigateTo("/company/grades")}
                    >
                        Grades
                    </button>
                    <span>/</span>
                    <span className="view-grade-breadcrumb-current">
                        {grade.grade_code}
                    </span>
                </div>

                <div className="view-grade-header-row">
                    <div className="view-grade-title-section">
                        <div className="view-grade-title-icon">
                            <Award size={30} strokeWidth={2} />
                        </div>
                        <div>
                            <h1>{grade.name}</h1>
                            <p>
                                Grade Code: <strong>{grade.grade_code}</strong> | URL Slug:{" "}
                                <code>/{grade.slug}</code>
                            </p>
                        </div>
                    </div>

                    <div className="view-grade-header-actions">
                        <button
                            type="button"
                            className="view-grade-btn back"
                            onClick={() => navigateTo("/company/grades")}
                        >
                            <ArrowLeft size={15} />
                            <span>Back</span>
                        </button>

                        <button
                            type="button"
                            className="view-grade-btn edit"
                            onClick={() => navigateTo(`/company/grades/${grade.id}/edit`)}
                        >
                            <Pencil size={15} />
                            <span>Edit Grade</span>
                        </button>

                        <button
                            type="button"
                            className="view-grade-btn status-toggle"
                            onClick={handleToggleStatus}
                            disabled={isUpdatingStatus}
                        >
                            {isUpdatingStatus ? (
                                <Loader2 size={15} className="grades-spinner" />
                            ) : grade.status === "active" ? (
                                <Ban size={15} color="#dc2626" />
                            ) : (
                                <CheckCircle2 size={15} color="#16a34a" />
                            )}
                            <span>{grade.status === "active" ? "Set Inactive" : "Set Active"}</span>
                        </button>

                        <button
                            type="button"
                            className="view-grade-btn delete"
                            onClick={handleDelete}
                            disabled={isDeleting}
                        >
                            <Trash2 size={15} />
                            <span>Delete</span>
                        </button>
                    </div>
                </div>
            </div>

            {/* Content Grid */}
            <div className="view-grade-content-grid">
                {/* Grade Overview Card */}
                <div className="view-grade-card">
                    <div className="view-grade-card-header">
                        <h2>
                            <Shield size={17} color="#1267e8" />
                            Grade Overview
                        </h2>
                        <span
                            className={`grade-status-badge ${grade.status}`}
                            style={{ cursor: "default" }}
                        >
                            {grade.status === "active" ? <CheckCircle2 size={12} /> : <Ban size={12} />}
                            <span>{grade.status === "active" ? "Active" : "Inactive"}</span>
                        </span>
                    </div>

                    <div className="view-grade-details-grid">
                        <div className="view-grade-detail-item">
                            <span className="view-grade-detail-label">
                                <Tag size={13} /> Grade Code
                            </span>
                            <span className="view-grade-detail-value">
                                <span className="grade-code-badge">{grade.grade_code}</span>
                            </span>
                        </div>

                        <div className="view-grade-detail-item">
                            <span className="view-grade-detail-label">
                                <Award size={13} /> Grade Name
                            </span>
                            <span className="view-grade-detail-value">{grade.name}</span>
                        </div>

                        <div className="view-grade-detail-item">
                            <span className="view-grade-detail-label">
                                <LinkIcon size={13} /> URL Slug
                            </span>
                            <span className="view-grade-detail-value">/{grade.slug}</span>
                        </div>

                        <div className="view-grade-detail-item">
                            <span className="view-grade-detail-label">
                                <FolderTree size={13} /> Primary Department
                            </span>
                            <span className="view-grade-detail-value">
                                {grade.department ? (
                                    `${grade.department.name} (${grade.department.department_code})`
                                ) : (
                                    <span style={{ color: "#94a3b8" }}>— Cross-Department —</span>
                                )}
                            </span>
                        </div>

                        <div className="view-grade-detail-item">
                            <span className="view-grade-detail-label">
                                <Building2 size={13} /> Company
                            </span>
                            <span className="view-grade-detail-value">
                                {grade.company?.name || activeCompany?.name || "N/A"}
                            </span>
                        </div>

                        <div className="view-grade-detail-item">
                            <span className="view-grade-detail-label">
                                <Layers size={13} /> Total Assigned Designations
                            </span>
                            <span className="view-grade-detail-value">
                                {assignedCount} {assignedCount === 1 ? "designation" : "designations"}
                            </span>
                        </div>

                        <div className="view-grade-detail-item">
                            <span className="view-grade-detail-label">
                                <Calendar size={13} /> Created At
                            </span>
                            <span className="view-grade-detail-value">
                                {formatDate(grade.created_at)}
                            </span>
                        </div>

                        <div className="view-grade-detail-item">
                            <span className="view-grade-detail-label">
                                <Clock size={13} /> Last Updated
                            </span>
                            <span className="view-grade-detail-value">
                                {formatDate(grade.updated_at)}
                            </span>
                        </div>
                    </div>

                    {grade.description && (
                        <div className="view-grade-description-box">
                            <strong style={{ display: "block", marginBottom: "4px", color: "#1e293b" }}>
                                Description / Grade Criteria:
                            </strong>
                            {grade.description}
                        </div>
                    )}
                </div>

                {/* Assigned Designations Card (Department-Wise) */}
                <div className="view-grade-card">
                    <div className="view-grade-card-header">
                        <h2>
                            <Briefcase size={17} color="#1267e8" />
                            Assigned Designations ({assignedCount})
                        </h2>

                        <button
                            type="button"
                            className="view-grade-btn edit"
                            style={{ height: "32px", fontSize: "12px", padding: "0 12px" }}
                            onClick={() => navigateTo(`/company/grades/${grade.id}/edit`)}
                        >
                            <Pencil size={13} />
                            <span>Manage Mappings</span>
                        </button>
                    </div>

                    <div className="view-grade-desig-section">
                        {assignedCount === 0 ? (
                            <div style={{ textAlign: "center", padding: "30px", color: "#64748b" }}>
                                <p style={{ margin: "0 0 10px", fontWeight: 600 }}>
                                    No designations currently assigned to this grade.
                                </p>
                                <button
                                    type="button"
                                    className="grades-add-button"
                                    onClick={() => navigateTo(`/company/grades/${grade.id}/edit`)}
                                    style={{ margin: "0 auto" }}
                                >
                                    <Pencil size={14} />
                                    <span>Assign Designations Now</span>
                                </button>
                            </div>
                        ) : (
                            groupedDesignations.map((group) => (
                                <div key={group.id} className="view-grade-desig-group">
                                    <div className="view-grade-desig-dept-header">
                                        <FolderTree size={15} color="#1267e8" />
                                        <span>{group.name}</span>
                                        <span className="grade-dept-badge">{group.code}</span>
                                        <span style={{ fontSize: "12px", color: "#64748b", fontWeight: 400 }}>
                                            ({group.items.length} mapped)
                                        </span>
                                    </div>

                                    <div className="view-grade-desig-grid">
                                        {group.items.map((desig) => (
                                            <div key={desig.id} className="view-grade-desig-card">
                                                <div className="view-grade-desig-icon">
                                                    <Briefcase size={18} />
                                                </div>
                                                <div className="view-grade-desig-info">
                                                    <div className="view-grade-desig-name">
                                                        {desig.name}
                                                    </div>
                                                    <div className="view-grade-desig-meta">
                                                        {desig.designation_code}
                                                    </div>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}
