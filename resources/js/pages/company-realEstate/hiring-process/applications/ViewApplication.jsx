import React, { useEffect, useState } from "react";
import {
    ArrowLeft,
    Award,
    Ban,
    Briefcase,
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    DollarSign,
    Download,
    ExternalLink,
    FileText,
    FolderTree,
    GitBranch,
    GraduationCap,
    Link as LinkIcon,
    Loader2,
    Mail,
    MapPin,
    Pencil,
    Phone,
    Shield,
    Tag,
    Trash2,
    User,
    UserCheck,
    Users,
} from "lucide-react";

import api from "../../../../services/api";
import sweetAlert from "../../../../utils/sweetAlert";
import "./ViewApplication.css";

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

const formatCTC = (val) => {
    if (val === null || val === undefined || val === "") return "Not Disclosed";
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

export default function ViewApplication({ navigateTo, applicationId, company }) {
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

    const [application, setApplication] = useState(null);
    const [isLoading, setIsLoading] = useState(true);
    const [isUpdatingStatus, setIsUpdatingStatus] = useState(false);
    const [isSchedulingInterview, setIsSchedulingInterview] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const loadApplication = async () => {
        setIsLoading(true);
        try {
            const response = await api.get(
                `/company/hiring-process/applications-show/${applicationId}`,
                { headers: getCompanyHeaders() }
            );
            if (response.data?.success && response.data?.data) {
                setApplication(response.data.data);
            } else {
                sweetAlert.error("Application details could not be found.");
            }
        } catch (error) {
            console.error("Failed to load application details:", error);
            sweetAlert.error("Failed to load application details.");
        } finally {
            setIsLoading(false);
        }
    };

    useEffect(() => {
        if (applicationId) {
            loadApplication();
        }
    }, [applicationId, activeCompany?.id]);

    const handleStatusTransition = async (newStatus, newStage = null) => {
        if (!application || isUpdatingStatus) return;

        const actionName = newStatus.charAt(0).toUpperCase() + newStatus.slice(1);
        const confirmation = await sweetAlert.confirm(
            `Are you sure you want to mark candidate "${application.full_name}" as "${newStatus}"?`,
            {
                title: `Update Status to ${actionName}?`,
                confirmText: `Yes, Set ${actionName}`,
            }
        );

        if (!confirmation.isConfirmed) return;

        setIsUpdatingStatus(true);
        try {
            const payload = { status: newStatus };
            if (newStage) payload.stage = newStage;

            const response = await api.patch(
                `/company/hiring-process/applications-status/${application.id}`,
                payload,
                { headers: getCompanyHeaders() }
            );

            if (response.data?.success) {
                setApplication(response.data.data);
                sweetAlert.success(`Candidate status updated to ${newStatus}.`);
            } else {
                sweetAlert.error(response.data?.message || "Failed to update status.");
            }
        } catch (error) {
            console.error("Status update error:", error);
            sweetAlert.error("Failed to update application status.");
        } finally {
            setIsUpdatingStatus(false);
        }
    };

    const handleDelete = async () => {
        if (!application || isDeleting) return;

        const confirmation = await sweetAlert.confirm(
            `Are you sure you want to delete application "${application.application_code}" for candidate "${application.full_name}"? This action cannot be undone.`,
            {
                title: "Delete Application?",
                confirmText: "Yes, Delete",
            }
        );

        if (!confirmation.isConfirmed) return;

        setIsDeleting(true);
        try {
            const response = await api.delete(
                `/company/hiring-process/applications-destroy/${application.id}`,
                { headers: getCompanyHeaders() }
            );

            if (response.data?.success) {
                await sweetAlert.success("Job application deleted successfully.");
                navigateTo("/company/hiring-process/applications");
            } else {
                sweetAlert.error(response.data?.message || "Unable to delete application.");
            }
        } catch (error) {
            console.error("Delete application error:", error);
            sweetAlert.error("Failed to delete application.");
        } finally {
            setIsDeleting(false);
        }
    };

    const handleScheduleInterview = async () => {
        if (!application) return;
        if (hasScheduledRoundOne(application)) {
            sweetAlert.info(
                "Round 1 is already scheduled. The Schedule Interview action is disabled until that round is completed or expires.",
                { title: "Round 1 Already Scheduled" }
            );
            return;
        }

        if (!application.designation_id && !application.designation) {
            sweetAlert.warning(
                `Cannot schedule interview: Candidate "${application.first_name} ${application.last_name || ""}" has no Designation assigned. Please edit the application and assign a designation first.`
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
        const confirmation = await sweetAlert.confirm(
            `Schedule Round 1 for candidate "${application.full_name || application.first_name}"?\n\nScheduled at: ${formattedNow}\nEvaluation deadline: ${deadline}\n\nThe 48-hour deadline will automatically disable this round. Round 1 does not send an email to the candidate or interviewer.`,
            {
                title: "Auto-Schedule Round 1",
                confirmText: "Yes, Schedule Round 1",
            }
        );
        if (!confirmation.isConfirmed) return;

        setIsSchedulingInterview(true);
        try {
            const response = await api.post(
                `/company/hiring-process/interviews/auto-schedule/${application.id}`,
                {},
                { headers: getCompanyHeaders() }
            );

            if (response.data?.success) {
                sweetAlert.success(
                    response.data.message || "Round 1 interview scheduled successfully!"
                );
                await loadApplication();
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
                const confirmation = await sweetAlert.confirm(
                    `${errMsg}\n\nWould you like to schedule Round 2 (Technical Round) now?`,
                    {
                        title: "Round 1 Already Passed",
                        confirmText: "Schedule Round 2",
                    }
                );
                if (confirmation.isConfirmed) {
                    navigateTo(`/company/hiring-process/interviews/schedule?application_id=${application.id}&round_type=technical`);
                }
            } else {
                sweetAlert.error(errMsg);
            }
        } finally {
            setIsSchedulingInterview(false);
        }
    };

    if (isLoading) {
        return (
            <div className="view-application-page">
                <div className="view-application-loading">
                    <Loader2 size={36} className="app-spinner" style={{ color: "#2563eb", marginBottom: "12px" }} />
                    <p>Loading candidate application details...</p>
                </div>
            </div>
        );
    }

    if (!application) {
        return (
            <div className="view-application-page">
                <div className="view-application-error">
                    <UserCheck size={42} color="#94a3b8" />
                    <h2>Application Not Found</h2>
                    <p>The requested candidate application does not exist or has been removed.</p>
                    <button
                        type="button"
                        className="view-application-btn back"
                        onClick={() => navigateTo("/company/hiring-process/applications")}
                    >
                        <ArrowLeft size={16} />
                        Back to Applications
                    </button>
                </div>
            </div>
        );
    }

    const isShortlisted = application.application_status === "shortlisted";
    const isInterview = application.application_status === "interview";
    const isHired = application.application_status === "hired";
    const isRejected = application.application_status === "rejected";

    return (
        <div className="view-application-page">
            {/* Header */}
            <div className="view-application-header">
                <div className="view-application-breadcrumb">
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/dashboard")}
                        className="view-application-breadcrumb-link"
                    >
                        <Building2 size={14} />
                        <span>Dashboard</span>
                    </button>
                    <span>/</span>
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/hiring-process/applications")}
                        className="view-application-breadcrumb-link"
                    >
                        <span>Hiring Process</span>
                    </button>
                    <span>/</span>
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/hiring-process/applications")}
                        className="view-application-breadcrumb-link"
                    >
                        <span>Applications</span>
                    </button>
                    <span>/</span>
                    <span className="view-application-breadcrumb-current">
                        {application.application_code}
                    </span>
                </div>

                <div className="view-application-header-row">
                    <div className="view-application-title-section">
                        <div className="view-application-title-icon">
                            <UserCheck size={28} />
                        </div>
                        <div>
                            <h1>
                                <span>{application.full_name || "Candidate Details"}</span>
                                <span className="view-application-code-badge">
                                    <Tag size={12} />
                                    {application.application_code}
                                </span>
                            </h1>
                            <p>Candidate screening profile, compensation, and hiring assessment.</p>
                        </div>
                    </div>

                    <div className="view-application-header-actions">
                        <button
                            type="button"
                            className="view-application-btn back"
                            onClick={() => navigateTo("/company/hiring-process/applications")}
                        >
                            <ArrowLeft size={16} />
                            <span>Back</span>
                        </button>

                        <button
                            type="button"
                            className="view-application-btn edit"
                            onClick={() =>
                                navigateTo(`/company/hiring-process/applications/${application.id}/edit`)
                            }
                        >
                            <Pencil size={15} />
                            <span>Edit</span>
                        </button>

                        <button
                            type="button"
                            className="view-application-btn delete"
                            onClick={handleDelete}
                            disabled={isDeleting}
                        >
                            <Trash2 size={15} />
                            <span>Delete</span>
                        </button>
                    </div>
                </div>
            </div>

            {/* Quick Status Action Banner */}
            <div className={`view-application-status-banner banner-${application.application_status}`}>
                <div className="banner-left">
                    {isHired ? (
                        <Award size={26} color="#059669" />
                    ) : isShortlisted ? (
                        <CheckCircle2 size={26} color="#10b981" />
                    ) : isInterview ? (
                        <Calendar size={26} color="#8b5cf6" />
                    ) : isRejected ? (
                        <Ban size={26} color="#ef4444" />
                    ) : (
                        <Clock size={26} color="#f59e0b" />
                    )}
                    <div>
                        <strong>
                            Status: <span style={{ textTransform: "capitalize" }}>{application.application_status}</span>
                            {" • "}
                            Stage: <span style={{ textTransform: "capitalize" }}>{application.current_stage || "Screening"}</span>
                        </strong>
                        <p>
                            {isHired
                                ? "Candidate has successfully cleared all rounds and been hired."
                                : isShortlisted
                                ? "Candidate is shortlisted and ready for technical / HR interview scheduling."
                                : isInterview
                                ? "Candidate is currently in interview evaluation round."
                                : isRejected
                                ? "Application has been archived or marked as rejected."
                                : "Application is in preliminary review and screening."}
                        </p>
                    </div>
                </div>

                <div className="banner-actions">
                    {!isHired && !isRejected && (
                        <button
                            type="button"
                            className="banner-action-btn interview"
                            onClick={handleScheduleInterview}
                            disabled={
                                isSchedulingInterview
                                || isUpdatingStatus
                                || (!application?.designation_id && !application?.designation)
                                || hasScheduledRoundOne(application)
                            }
                            title={
                                hasScheduledRoundOne(application)
                                    ? "Round 1 is already scheduled"
                                    : (!application?.designation_id && !application?.designation
                                        ? "Assign Designation first to schedule interview"
                                        : "Auto-Schedule Round 1 (Written Assessment)")
                            }
                            style={
                                ((!application?.designation_id && !application?.designation)
                                    || hasScheduledRoundOne(application))
                                    ? { opacity: 0.6, cursor: "not-allowed" }
                                    : {}
                            }
                        >
                            {isSchedulingInterview ? (
                                <Loader2 size={14} className="animate-spin" />
                            ) : (
                                <Calendar size={14} />
                            )}
                            <span>{isSchedulingInterview ? "Scheduling..." : "Schedule Interview"}</span>
                        </button>
                    )}

                    {!isRejected && (
                        <button
                            type="button"
                            className="banner-action-btn reject"
                            onClick={() => handleStatusTransition("rejected", "rejected")}
                            disabled={isUpdatingStatus}
                        >
                            <Ban size={14} />
                            <span>Reject</span>
                        </button>
                    )}
                </div>
            </div>

            {/* Main Content Grid */}
            <div className="view-application-grid">
                {/* Card 1: Candidate Overview */}
                <div className="view-application-card">
                    <div className="view-application-card-header">
                        <h2 className="view-application-card-title">
                            <User size={18} />
                            <span>Candidate Profile</span>
                        </h2>
                    </div>

                    <div className="view-application-card-body">
                        <div className="view-application-fields-grid">
                            <div className="view-field">
                                <span className="field-label">
                                    <User size={13} /> Full Name
                                </span>
                                <span className="field-value font-bold">
                                    {application.full_name}
                                </span>
                            </div>

                            <div className="view-field">
                                <span className="field-label">
                                    <Mail size={13} /> Email Address
                                </span>
                                <span className="field-value link-style">
                                    <a href={`mailto:${application.email}`}>{application.email}</a>
                                </span>
                            </div>

                            <div className="view-field">
                                <span className="field-label">
                                    <Phone size={13} /> Primary Phone
                                </span>
                                <span className="field-value font-mono">
                                    <a href={`tel:${application.phone}`}>{application.phone}</a>
                                </span>
                            </div>

                            {application.alternate_phone && (
                                <div className="view-field">
                                    <span className="field-label">
                                        <Phone size={13} /> Alternate Phone
                                    </span>
                                    <span className="field-value font-mono">
                                        {application.alternate_phone}
                                    </span>
                                </div>
                            )}

                            <div className="view-field">
                                <span className="field-label">
                                    <MapPin size={13} /> Location
                                </span>
                                <span className="field-value">
                                    {application.current_location || "Not Provided"}
                                </span>
                            </div>

                            <div className="view-field">
                                <span className="field-label">
                                    <Calendar size={13} /> Date of Birth
                                </span>
                                <span className="field-value">
                                    {application.date_of_birth ? formatDate(application.date_of_birth) : "Not Specified"}
                                </span>
                            </div>

                            <div className="view-field">
                                <span className="field-label">
                                    <User size={13} /> Gender
                                </span>
                                <span className="field-value">
                                    {application.gender || "Not Specified"}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Card 2: Qualifications & Experience */}
                <div className="view-application-card">
                    <div className="view-application-card-header">
                        <h2 className="view-application-card-title">
                            <GraduationCap size={18} />
                            <span>Professional & Compensation</span>
                        </h2>
                    </div>

                    <div className="view-application-card-body">
                        <div className="view-application-fields-grid">
                            <div className="view-field">
                                <span className="field-label">
                                    <GraduationCap size={13} /> Highest Qualification
                                </span>
                                <span className="field-value font-bold">
                                    {application.highest_qualification || "Not Disclosed"}
                                </span>
                            </div>

                            <div className="view-field">
                                <span className="field-label">
                                    <Briefcase size={13} /> Total Experience
                                </span>
                                <span className="field-value highlight-pill">
                                    {application.total_experience_years !== null && application.total_experience_years !== undefined
                                        ? `${Number(application.total_experience_years).toFixed(1)} Years`
                                        : "Fresher / Not Specified"}
                                </span>
                            </div>

                            <div className="view-field">
                                <span className="field-label">
                                    <DollarSign size={13} /> Current CTC
                                </span>
                                <span className="field-value">
                                    {formatCTC(application.current_ctc)}
                                </span>
                            </div>

                            <div className="view-field">
                                <span className="field-label">
                                    <DollarSign size={13} /> Expected CTC
                                </span>
                                <span className="field-value text-success font-bold">
                                    {formatCTC(application.expected_ctc)}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Card 3: Organizational Placement */}
                <div className="view-application-card">
                    <div className="view-application-card-header">
                        <h2 className="view-application-card-title">
                            <Building2 size={18} />
                            <span>Applied Position & Department</span>
                        </h2>
                    </div>

                    <div className="view-application-card-body">
                        <div className="view-application-fields-grid">
                            <div className="view-field">
                                <span className="field-label">
                                    <FolderTree size={13} /> Department
                                </span>
                                <span className="field-value">
                                    {application.department ? (
                                        <strong>
                                            {application.department.name} ({application.department.department_code})
                                        </strong>
                                    ) : (
                                        <span className="text-muted">General / Not Assigned</span>
                                    )}
                                </span>
                            </div>

                            <div className="view-field">
                                <span className="field-label">
                                    <Briefcase size={13} /> Designation / Role
                                </span>
                                <span className="field-value">
                                    {application.designation ? (
                                        <strong>
                                            {application.designation.name} ({application.designation.designation_code})
                                        </strong>
                                    ) : (
                                        <span className="text-muted">Not Specified</span>
                                    )}
                                </span>
                            </div>

                            <div className="view-field">
                                <span className="field-label">
                                    <GitBranch size={13} /> Branch Office
                                </span>
                                <span className="field-value">
                                    {application.branch ? (
                                        <span>
                                            {application.branch.name} ({application.branch.code})
                                        </span>
                                    ) : (
                                        <span className="text-muted">All Branches / Headquarters</span>
                                    )}
                                </span>
                            </div>

                            {application.source_system && (
                                <div className="view-field">
                                    <span className="field-label">
                                        <LinkIcon size={13} /> Source System
                                    </span>
                                    <span className="field-value code-style">
                                        {application.source_system}
                                    </span>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* Card 4: Resume & Attachments */}
                <div className="view-application-card">
                    <div className="view-application-card-header">
                        <h2 className="view-application-card-title">
                            <FileText size={18} />
                            <span>Resume & Documentation</span>
                        </h2>
                    </div>

                    <div className="view-application-card-body" style={{ display: "flex", flexDirection: "column", gap: "14px" }}>
                        {/* 1. Resume Document */}
                        {application.resume_path ? (() => {
                            let viewUrl = application.resume_path;
                            try {
                                const match = application.resume_path.match(/\/storage\/resumes\/[^?#\s]+/i);
                                if (match) {
                                    viewUrl = match[0];
                                }
                            } catch {
                                // keep raw
                            }
                            const downloadUrl = `/api/company/hiring-process/applications-resume/${application.id}?download=1`;
                            const resumeDoc = (application.documents || []).find((d) => d.document_type === "resume");
                            const fileName = application.resume_document_name || resumeDoc?.original_name || application.resume_path.split("/").pop() || "Resume.pdf";

                            return (
                                <div className="resume-download-box">
                                    <div className="resume-info">
                                        <FileText size={26} color="#1267e8" />
                                        <div>
                                            <strong>Candidate Resume / CV Document</strong>
                                            <p className="resume-filename-text">{fileName}</p>
                                        </div>
                                    </div>

                                    <div className="resume-actions-group">
                                        <a
                                            href={viewUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="resume-download-button view"
                                            title="View resume in new tab"
                                        >
                                            <ExternalLink size={15} />
                                            <span>View Resume</span>
                                        </a>

                                        <a
                                            href={downloadUrl}
                                            download
                                            className="resume-download-button download"
                                            title="Download resume PDF to device"
                                        >
                                            <Download size={15} />
                                            <span>Download</span>
                                        </a>
                                    </div>
                                </div>
                            );
                        })() : (
                            <div className="no-resume-box">
                                <FileText size={20} color="#94a3b8" />
                                <span>No resume document or external link provided for this applicant.</span>
                            </div>
                        )}

                        {/* 2. Additional Document */}
                        {(() => {
                            const addDoc = (application.documents || []).find((d) => d.document_type === "additional");
                            const addPath = application.additional_document_path || addDoc?.file_path;
                            if (!addPath) return null;

                            let viewUrl = addPath;
                            try {
                                const match = addPath.match(/\/storage\/documents\/[^?#\s]+/i);
                                if (match) {
                                    viewUrl = match[0];
                                }
                            } catch {
                                // keep raw
                            }
                            const downloadUrl = `/api/company/hiring-process/applications-document/${application.id}?download=1`;
                            const fileName = application.additional_document_name || addDoc?.original_name || addPath.split("/").pop() || "Additional_Document.pdf";

                            return (
                                <div className="resume-download-box" style={{ borderTop: "1px dashed #e2e8f0", paddingTop: "14px" }}>
                                    <div className="resume-info">
                                        <FileText size={26} color="#10b981" />
                                        <div>
                                            <strong>Additional Document / Attachment</strong>
                                            <p className="resume-filename-text">{fileName}</p>
                                        </div>
                                    </div>

                                    <div className="resume-actions-group">
                                        <a
                                            href={viewUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="resume-download-button view"
                                            title="View additional document in new tab"
                                        >
                                            <ExternalLink size={15} />
                                            <span>View Document</span>
                                        </a>

                                        <a
                                            href={downloadUrl}
                                            download
                                            className="resume-download-button download"
                                            title="Download additional document"
                                            style={{ background: "#059669" }}
                                        >
                                            <Download size={15} />
                                            <span>Download</span>
                                        </a>
                                    </div>
                                </div>
                            );
                        })()}
                    </div>
                </div>

                {/* Card 5: Screening Remarks & Assessment Notes (Full Width if present) */}
                {application.screening_remarks && (
                    <div className="view-application-card full-width">
                        <div className="view-application-card-header">
                            <h2 className="view-application-card-title">
                                <FileText size={18} />
                                <span>Screening Remarks & Assessment Notes</span>
                            </h2>
                        </div>
                        <div className="view-application-card-body">
                            <div className="remarks-box">
                                {application.screening_remarks}
                            </div>
                        </div>
                    </div>
                )}

                {/* Card 6: Rejection Reason (if rejected) */}
                {application.rejection_reason && (
                    <div className="view-application-card full-width">
                        <div className="view-application-card-header">
                            <h2 className="view-application-card-title text-danger">
                                <Ban size={18} />
                                <span>Rejection Reason</span>
                            </h2>
                        </div>
                        <div className="view-application-card-body">
                            <div className="remarks-box rejection">
                                {application.rejection_reason}
                            </div>
                        </div>
                    </div>
                )}
            </div>

            {/* Audit Row */}
            <div className="view-application-audit-row">
                <div className="audit-item">
                    <Clock size={13} />
                    <span>Submitted On: {formatDate(application.submitted_at || application.created_at)}</span>
                </div>
                {application.shortlisted_at && (
                    <div className="audit-item">
                        <CheckCircle2 size={13} color="#10b981" />
                        <span>Shortlisted On: {formatDate(application.shortlisted_at)}</span>
                    </div>
                )}
                {application.updated_at && (
                    <div className="audit-item">
                        <Calendar size={13} />
                        <span>Last Updated: {formatDate(application.updated_at)}</span>
                    </div>
                )}
            </div>
        </div>
    );
}
