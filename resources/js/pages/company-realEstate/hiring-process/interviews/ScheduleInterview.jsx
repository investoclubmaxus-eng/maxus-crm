import React, { useEffect, useState, useRef } from "react";
import {
    ArrowLeft,
    Building,
    CalendarCheck,
    CalendarPlus,
    CalendarSync,
    Check,
    Clock,
    DollarSign,
    ExternalLink,
    FileSpreadsheet,
    FileText,
    GitBranch,
    Info,
    Lock,
    Mail,
    MapPin,
    Phone,
    RotateCcw,
    Search,
    ShieldAlert,
    ShieldCheck,
    Tag,
    Upload,
    User,
    UserCheck,
    Video,
    X,
    XCircle,
} from "lucide-react";

import api from "../../../../services/api";
import sweetAlert from "../../../../utils/sweetAlert";
import InterviewDateTimePicker, {
    getAvailableScheduleTimes,
    getDefaultScheduleSlot,
} from "./InterviewDateTimePicker";
import "./ScheduleInterview.css";

export default function ScheduleInterview({ navigateTo, applicationId: propAppId, company }) {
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

    const urlParams = (() => {
        try {
            return new URLSearchParams(window.location.search);
        } catch {
            return new URLSearchParams();
        }
    })();

    const resolvedAppId = (() => {
        if (propAppId) return Number(propAppId);
        const q = urlParams.get("application_id");
        if (q) return Number(q);
        return null;
    })();

    const resolvedScheduleId = (() => {
        const q = urlParams.get("schedule_id");
        if (q) return Number(q);
        return null;
    })();

    const resolvedMode = (() => {
        const m = urlParams.get("mode");
        if (m === "edit" || m === "reschedule") return "reschedule";
        if (resolvedScheduleId) return "reschedule";
        return "create";
    })();

    const [applicationsList, setApplicationsList] = useState([]);
    const [isLoadingApplications, setIsLoadingApplications] = useState(false);

    // Branches from API
    const [branchesList, setBranchesList] = useState([]);
    const [isLoadingBranches, setIsLoadingBranches] = useState(false);
    const [hasLoadedBranches, setHasLoadedBranches] = useState(false);

    const [applicationId, setApplicationId] = useState(resolvedAppId || "");
    const [dossier, setDossier] = useState(null);
    const [isLoadingDossier, setIsLoadingDossier] = useState(false);
    const [interviewCode, setInterviewCode] = useState("");
    const [roundType, setRoundType] = useState("technical");
    const [attemptNumber, setAttemptNumber] = useState(1);
    const [initialScheduleSlot] = useState(() => getDefaultScheduleSlot());
    const [scheduleDate, setScheduleDate] = useState(initialScheduleSlot.date);
    const [scheduleTime, setScheduleTime] = useState(initialScheduleSlot.time);
    const [durationMinutes, setDurationMinutes] = useState(45);
    const [interviewerId, setInterviewerId] = useState("");
    const [interviewerName, setInterviewerName] = useState("");
    const [interviewerEmail, setInterviewerEmail] = useState("");
    const [branchId, setBranchId] = useState("");
    const [meetingType, setMeetingType] = useState("online");
    const [meetingLink, setMeetingLink] = useState("");
    const [location, setLocation] = useState("");
    const [remarks, setRemarks] = useState("");
    const [formMode, setFormMode] = useState(resolvedMode);
    const [isSubmitting, setIsSubmitting] = useState(false);

    const [assessmentFile, setAssessmentFile] = useState(null);
    const [assessmentFileName, setAssessmentFileName] = useState("");
    const assessmentInputRef = useRef(null);

    const [scheduleId, setScheduleId] = useState(resolvedScheduleId);
    const [rescheduleReason, setRescheduleReason] = useState("");
    const [isLoadingSchedule, setIsLoadingSchedule] = useState(false);

    const loadApplicationsList = async () => {
        setIsLoadingApplications(true);
        try {
            const res = await api.get("/company/hiring-process/applications", {
                headers: getCompanyHeaders(),
            });
            if (res.data?.data) {
                const list = Array.isArray(res.data.data) ? res.data.data : [];
                setApplicationsList(list);
                if (resolvedAppId) {
                    const found = list.find((a) => a.id === resolvedAppId);
                    if (found) setApplicationId(found.id);
                }
            }
        } catch (err) {
            console.warn("Could not load applications list:", err);
        } finally {
            setIsLoadingApplications(false);
        }
    };

    // Load branches from GET /company/branches
    const loadBranches = async () => {
        setIsLoadingBranches(true);
        setHasLoadedBranches(false);
        try {
            const res = await api.get("/company/branches", {
                headers: getCompanyHeaders(),
            });
            let list = [];
            if (Array.isArray(res.data?.data)) {
                list = res.data.data;
            } else if (Array.isArray(res.data?.data?.data)) {
                list = res.data.data.data;
            } else if (Array.isArray(res.data?.branches)) {
                list = res.data.branches;
            } else if (Array.isArray(res.data)) {
                list = res.data;
            }
            // Keep only active if status field exists
            list = list.filter((b) => {
                if (b.status == null) return true;
                const s = String(b.status).toLowerCase();
                return s === "active" || s === "1" || s === "true";
            });
            setBranchesList(list);
            if (list.length === 0) {
                setBranchId("0");
            }
        } catch (err) {
            console.warn("Could not load branches:", err);
            setBranchesList([]);
            setBranchId("0");
        } finally {
            setIsLoadingBranches(false);
            setHasLoadedBranches(true);
        }
    };

    const computeNextAttempt = (data, type) => {
        if (!data) return 1;
        const roundKey = type || "written";
        const roundData = data.rounds?.[roundKey];
        if (roundData?.next_attempt) return Number(roundData.next_attempt);
        if (roundData?.attempt_count != null) return Number(roundData.attempt_count) + 1;
        if (roundData?.max_attempt != null) return Number(roundData.max_attempt) + 1;
        const schedules = data.all_schedules || [];
        const sameRound = schedules.filter(
            (s) => (s.round_type || s.round) === roundKey
        );
        if (sameRound.length > 0) {
            const maxAttempt = Math.max(
                ...sameRound.map((s) => Number(s.attempt_number) || 1)
            );
            return maxAttempt + 1;
        }
        if (roundData?.evaluation || roundData?.schedule) return 2;
        return 1;
    };

    const loadCandidateDossier = async (appId) => {
        if (!appId) return;
        setIsLoadingDossier(true);
        try {
            const res = await api.get(`/company/hiring-process/interviews/dossier/${appId}`, {
                headers: getCompanyHeaders(),
            });
            if (res.data?.success && res.data?.data) {
                const data = res.data.data;
                setDossier(data);
                if (data.application?.branch?.id) {
                    setBranchId(String(data.application.branch.id));
                }
                const suggestedRound = data.rounds?.final?.can_schedule
                    ? "final"
                    : "technical";
                setRoundType(suggestedRound);
                if (formMode === "create") {
                    setAttemptNumber(computeNextAttempt(data, suggestedRound));
                }
            }
        } catch (err) {
            console.warn("Unable to load dossier for application:", appId);
        } finally {
            setIsLoadingDossier(false);
        }
    };

    const loadNextCode = async () => {
        try {
            const res = await api.get("/company/hiring-process/interviews/next-code", {
                headers: getCompanyHeaders(),
            });
            if (res.data?.success && res.data?.code) {
                setInterviewCode(res.data.code);
            }
        } catch {
            setInterviewCode("INT-2026-0001");
        }
    };

    const loadExistingSchedule = async (sid) => {
        if (!sid) return;
        setIsLoadingSchedule(true);
        try {
            const res = await api.get(`/company/hiring-process/interviews/${sid}`, {
                headers: getCompanyHeaders(),
            });
            if (res.data?.success && res.data?.data) {
                const s = res.data.data;
                setInterviewCode(s.interview_code || "");
                setApplicationId(s.application_id || "");
                setBranchId(s.branch_id != null ? String(s.branch_id) : "");
                setRoundType(s.round_type || "written");
                const existingAttempt = Number(s.attempt_number) || 1;
                setAttemptNumber(existingAttempt + 1);
                if (s.scheduled_at) {
                    const parts = s.scheduled_at.split(" ");
                    if (parts.length >= 2) {
                        setScheduleDate(parts[0]);
                        setScheduleTime(parts[1].substring(0, 5));
                    }
                }
                setDurationMinutes(s.duration_minutes || 45);
                setInterviewerId(s.interviewer_id || "");
                setInterviewerName(s.interviewer_name || "");
                setInterviewerEmail(s.interviewer_email || "");
                setMeetingType(s.meeting_type || "online");
                setMeetingLink(s.meeting_link || "");
                setLocation(s.location || "");
                setRemarks(s.remarks || "");
            }
        } catch (err) {
            console.warn("Unable to load schedule:", sid, err);
            sweetAlert.error("Could not load existing interview schedule for editing.");
        } finally {
            setIsLoadingSchedule(false);
        }
    };

    useEffect(() => {
        loadApplicationsList();
        loadNextCode();
        loadBranches();
    }, [activeCompany?.id]);

    useEffect(() => {
        if (applicationId) {
            loadCandidateDossier(applicationId);
        } else {
            setDossier(null);
        }
    }, [applicationId, activeCompany?.id]);

    useEffect(() => {
        if (formMode === "reschedule" && scheduleId) {
            loadExistingSchedule(scheduleId);
        }
    }, [scheduleId]);

    const hasNoBranches = hasLoadedBranches && !isLoadingBranches && branchesList.length === 0;

    useEffect(() => {
        if (hasNoBranches && branchId !== "0") {
            setBranchId("0");
        }
    }, [hasNoBranches, branchId]);

    useEffect(() => {
        if (formMode === "create" && dossier) {
            setAttemptNumber(computeNextAttempt(dossier, roundType));
        }
    }, [roundType, dossier, formMode]);

    const handleMeetingTypeChange = (type) => {
        setMeetingType(type);
        if (type !== "online") {
            setMeetingLink("");
        }
    };

    const isRoundCompleted = (type) => {
        if (!dossier) return false;
        if (type === "written") return Boolean(dossier.rounds?.written?.is_cleared);
        if (type === "technical") return Boolean(dossier.rounds?.technical?.is_cleared);
        if (type === "final") return Boolean(dossier.rounds?.final?.evaluation);
        return false;
    };

    const checkRoundEligible = (type) => {
        if (!dossier) return true;
        const roundData = dossier.rounds?.[type];
        const isCurrentRescheduleRound = formMode === "reschedule"
            && Number(roundData?.schedule?.id) === Number(scheduleId);
        if (isCurrentRescheduleRound) {
            return Boolean(roundData?.can_reschedule);
        }
        if (dossier.rounds?.[type]?.is_expired) return false;
        if (type === "written") return !isRoundCompleted("written");
        if (type === "technical") {
            return isRoundCompleted("written")
                && !roundData?.schedule
                && !roundData?.evaluation
                && !isRoundCompleted("technical");
        }
        if (type === "final") return Boolean(roundData?.can_schedule);
        return true;
    };

    const selectedScheduleExpired = formMode === "reschedule"
        && dossier?.all_schedules?.some((schedule) => Number(schedule.id) === Number(scheduleId) && schedule.is_expired);
    const selectedScheduleCannotBeRescheduled = formMode === "reschedule"
        && !checkRoundEligible(roundType);

    const hasDesignation = Boolean(
        dossier?.has_designation ??
        (dossier?.application?.designation_id || dossier?.application?.designation?.name || dossier?.application?.designation)
    );

    const handleApplicationSelect = (e) => {
        const selectedId = e.target.value;
        setApplicationId(selectedId ? Number(selectedId) : "");
    };

    const handleAssessmentFileChange = (e) => {
        const file = e.target.files?.[0];
        if (file) {
            setAssessmentFile(file);
            setAssessmentFileName(file.name);
        }
    };

    const clearAssessmentFile = () => {
        setAssessmentFile(null);
        setAssessmentFileName("");
        if (assessmentInputRef.current) assessmentInputRef.current.value = "";
    };

    const getBranchLabel = (b) => {
        if (!b) return "";
        const code = b.code || b.branch_code || "";
        const name = b.name || b.branch_name || b.title || `Branch #${b.id}`;
        return code ? `${code} — ${name}` : name;
    };

    const handleFormSubmit = async (e) => {
        e.preventDefault();

        if (!applicationId) {
            sweetAlert.error("Please select an application (candidate) first.");
            return;
        }

        if (!hasDesignation) {
            sweetAlert.error("Cannot schedule interview: Candidate has no Designation / Role assigned. Please edit the application and assign a designation first.");
            return;
        }

        if (isRoundCompleted(roundType)) {
            sweetAlert.error(`Cannot schedule ${roundType} round: Candidate has already completed and cleared this round.`);
            return;
        }

        if (dossier?.rounds?.[roundType]?.is_expired || selectedScheduleExpired) {
            const deadlineHours = ["technical", "final"].includes(roundType) ? 24 : 48;
            sweetAlert.error(`This candidate round is auto-disabled after ${deadlineHours} hours. No further actions are allowed.`);
            return;
        }

        if (!checkRoundEligible(roundType)) {
            const prevRound = roundType === "technical" ? "Written Round" : "Technical Round";
            sweetAlert.error(`Cannot schedule ${roundType} round: Candidate has not cleared ${prevRound} yet.`);
            return;
        }

        const submissionTime = new Date();
        const isAvailableTime = getAvailableScheduleTimes(
            scheduleDate,
            submissionTime
        ).some(({ value }) => value === scheduleTime);

        if (!isAvailableTime) {
            sweetAlert.error(
                "Please select a future interview time between 10:00 AM and 8:00 PM."
            );
            return;
        }

        const scheduledAtDate = new Date(`${scheduleDate}T${scheduleTime}:00`);
        if (Number.isNaN(scheduledAtDate.getTime()) || scheduledAtDate <= new Date()) {
            sweetAlert.error("Please select a future date and time for the interview.");
            return;
        }
        if (scheduledAtDate > new Date(Date.now() + 48 * 60 * 60 * 1000)) {
            sweetAlert.error("Interview evaluation must be scheduled within 48 hours from now.");
            return;
        }

        setIsSubmitting(true);
        try {
            const scheduledAt = `${scheduleDate} ${scheduleTime}:00`;
            const resolvedBranchId = hasNoBranches
                ? 0
                : (branchId !== "" && branchId !== null ? Number(branchId) : (dossier?.application?.branch_id || 0));
            const hasFile = Boolean(assessmentFile);
            let payload;
            const headers = { ...getCompanyHeaders() };

            if (hasFile) {
                payload = new FormData();
                payload.append("interview_code", interviewCode);
                payload.append("application_id", String(Number(applicationId)));
                payload.append("branch_id", String(resolvedBranchId));
                payload.append("round_type", roundType);
                payload.append("attempt_number", String(Number(attemptNumber)));
                payload.append("scheduled_at", scheduledAt);
                if (roundType !== "written") {
                    payload.append("duration_minutes", String(Number(durationMinutes)));
                }
                if (interviewerId) payload.append("interviewer_id", String(Number(interviewerId)));
                payload.append("interviewer_name", interviewerName);
                payload.append("interviewer_email", interviewerEmail);
                payload.append("meeting_type", meetingType);
                if (meetingType === "online") {
                    payload.append("meeting_link", meetingLink || "");
                } else {
                    payload.append("location", location || "");
                }
                payload.append("remarks", remarks || "");
                payload.append("assessment_file", assessmentFile);
                if (formMode === "reschedule" && scheduleId) {
                    payload.append("reschedule_reason", rescheduleReason);
                }
            } else {
                payload = {
                    interview_code: interviewCode,
                    application_id: Number(applicationId),
                    branch_id: resolvedBranchId,
                    round_type: roundType,
                    attempt_number: Number(attemptNumber),
                    scheduled_at: scheduledAt,
                    duration_minutes: roundType === "written" ? null : Number(durationMinutes),
                    interviewer_id: interviewerId ? Number(interviewerId) : null,
                    interviewer_name: interviewerName,
                    interviewer_email: interviewerEmail,
                    meeting_type: meetingType,
                    meeting_link: meetingType === "online" ? meetingLink : null,
                    location: meetingType !== "online" ? location : null,
                    remarks: remarks,
                };
                if (formMode === "reschedule" && scheduleId) {
                    payload.reschedule_reason = rescheduleReason;
                }
            }

            if (formMode === "reschedule" && scheduleId) {
                const res = await api.post(
                    `/company/hiring-process/interviews-reschedule/${scheduleId}`,
                    payload,
                    { headers }
                );
                if (res.data?.success) {
                    sweetAlert.success(`Interview rescheduled successfully! Updated appointment emails dispatched.`);
                    loadCandidateDossier(applicationId);
                }
            } else {
                const res = await api.post("/company/hiring-process/interviews-store", payload, { headers });
                if (res.data?.success) {
                    sweetAlert.success(
                        `Interview for ${roundType.toUpperCase()} round scheduled! Appointment emails dispatched to candidate and interviewer.`
                    );
                    loadCandidateDossier(applicationId);
                    loadNextCode();
                    clearAssessmentFile();
                }
            }
        } catch (err) {
            const msg = err.response?.data?.message || "Failed to schedule interview.";
            sweetAlert.error(msg);
        } finally {
            setIsSubmitting(false);
        }
    };

    const getDocumentUrl = (path) => {
        if (!path) return null;
        if (path.startsWith("http")) return path;
        return `/storage/${path}`;
    };

    return (
        <div className="sched-interview-page">
            <div className="sched-page-header">
                <div className="sched-breadcrumb">
                    <button type="button" className="sched-breadcrumb-btn" onClick={() => navigateTo("/company/dashboard")}>
                        Dashboard
                    </button>
                    <span>/</span>
                    <button type="button" className="sched-breadcrumb-btn" onClick={() => navigateTo("/company/hiring-process/applications")}>
                        Applications
                    </button>
                    <span>/</span>
                    <button type="button" className="sched-breadcrumb-btn" onClick={() => navigateTo("/company/hiring-process/interviews")}>
                        Interviews
                    </button>
                    <span>/</span>
                    <span style={{ color: "#282B80", fontWeight: 600 }}>
                        {formMode === "reschedule" ? "Reschedule Interview" : "Schedule Interview"}
                    </span>
                </div>
            </div>

            <div className="sched-application-selector">
                <div className="sched-selector-header">
                    <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
                        <Search size={16} color="#282B80" />
                        <span className="sched-selector-title">Select Application (Candidate)</span>
                    </div>
                    <span style={{ fontSize: 11, color: "#64748b" }}>
                        {applicationsList.length} application{applicationsList.length !== 1 ? "s" : ""} found
                    </span>
                </div>
                <div style={{ padding: "14px 20px" }}>
                    <select
                        className="form-select-control"
                        value={applicationId}
                        onChange={handleApplicationSelect}
                        style={{ fontSize: 14, padding: "10px 14px" }}
                    >
                        <option value="">— Choose an Application —</option>
                        {applicationsList.map((app) => (
                            <option key={app.id} value={app.id}>
                                {app.application_code || `APP-${app.id}`} — {app.full_name || app.name || "Unknown Candidate"}
                            </option>
                        ))}
                    </select>
                    {isLoadingApplications && (
                        <div style={{ fontSize: 12, color: "#64748b", marginTop: 6 }}>Loading applications...</div>
                    )}
                </div>
            </div>

            {applicationId && dossier?.application && (
                <div className="sched-candidate-details-card">
                    <div className="sched-candidate-details-header">
                        <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
                            <UserCheck size={16} color="#282B80" />
                            <span style={{ fontSize: 13.5, fontWeight: 700, color: "#0f172a" }}>Candidate Details</span>
                        </div>
                        <div className="context-pills">
                            <span className="context-tag app">
                                {dossier.application.application_code || `APP-${applicationId}`}
                            </span>
                            <span className="context-tag stage">
                                {dossier.application.application_status
                                    ? dossier.application.application_status.replace(/_/g, " ").toUpperCase()
                                    : "ACTIVE"}
                            </span>
                        </div>
                    </div>
                    <div className="sched-candidate-details-body">
                        <div className="sched-candidate-info-grid">
                            <div className="sched-candidate-info-item">
                                <span className="sched-info-label"><User size={12} /> Full Name</span>
                                <span className="sched-info-value">{dossier.application.full_name || "—"}</span>
                            </div>
                            <div className="sched-candidate-info-item">
                                <span className="sched-info-label"><Mail size={12} /> Email</span>
                                <span className="sched-info-value">{dossier.application.email || "—"}</span>
                            </div>
                            <div className="sched-candidate-info-item">
                                <span className="sched-info-label"><Phone size={12} /> Phone</span>
                                <span className="sched-info-value">{dossier.application.phone || "—"}</span>
                            </div>
                            <div className="sched-candidate-info-item">
                                <span className="sched-info-label"><Building size={12} /> Department</span>
                                <span className="sched-info-value">{dossier.application.department?.name || "—"}</span>
                            </div>
                            <div className="sched-candidate-info-item">
                                <span className="sched-info-label"><Tag size={12} /> Designation</span>
                                <span className="sched-info-value">{dossier.application.designation?.name || dossier.application.designation || "—"}</span>
                            </div>
                            <div className="sched-candidate-info-item">
                                <span className="sched-info-label"><MapPin size={12} /> Branch</span>

                                <span className="sched-info-value">{dossier.application.branch?.name || "—"}</span>
                            </div>
                            <div className="sched-candidate-info-item">
                                <span className="sched-info-label"><GitBranch size={12} /> Current Stage</span>
                                <span className="sched-info-value" style={{ textTransform: "capitalize" }}>
                                    {dossier.application.current_stage || "—"}
                                </span>
                            </div>
                            <div className="sched-candidate-info-item">
                                <span className="sched-info-label"><DollarSign size={12} /> Expected CTC</span>
                                <span className="sched-info-value">
                                    {dossier.application.expected_ctc ? `₹${dossier.application.expected_ctc} LPA` : "—"}
                                </span>
                            </div>
                            <div className="sched-candidate-info-item">
                                <span className="sched-info-label"><Clock size={12} /> Total Experience</span>
                                <span className="sched-info-value">
                                    {dossier.application.total_experience ? `${dossier.application.total_experience} years` : "—"}
                                </span>
                            </div>
                        </div>
                        <div className="sched-candidate-docs">
                            <span style={{ fontSize: 11.5, fontWeight: 700, color: "#94a3b8", textTransform: "uppercase", letterSpacing: 0.5 }}>
                                Documents
                            </span>
                            <div className="sched-docs-row">
                                {(dossier.application.resume_path || dossier.documents?.resume_path) && (
                                    <a href={getDocumentUrl(dossier.application.resume_path || dossier.documents?.resume_path)} target="_blank" rel="noopener noreferrer" className="sched-doc-link">
                                        <FileText size={14} /><span>Resume / CV</span><ExternalLink size={11} />
                                    </a>
                                )}
                                {(dossier.application.additional_document_path || dossier.documents?.additional_document_path) && (
                                    <a href={getDocumentUrl(dossier.application.additional_document_path || dossier.documents?.additional_document_path)} target="_blank" rel="noopener noreferrer" className="sched-doc-link">
                                        <FileSpreadsheet size={14} /><span>Additional Document</span><ExternalLink size={11} />
                                    </a>
                                )}
                                {dossier.documents && Array.isArray(dossier.documents) && dossier.documents.map((doc, idx) => (
                                    <a key={idx} href={getDocumentUrl(doc.file_path || doc.path)} target="_blank" rel="noopener noreferrer" className="sched-doc-link">
                                        <FileText size={14} /><span>{doc.document_name || doc.name || `Document ${idx + 1}`}</span><ExternalLink size={11} />
                                    </a>
                                ))}
                                {!dossier.application.resume_path && !dossier.documents?.resume_path &&
                                 !dossier.application.additional_document_path && !dossier.documents?.additional_document_path &&
                                 (!dossier.documents || !Array.isArray(dossier.documents) || dossier.documents.length === 0) && (
                                    <span style={{ fontSize: 12, color: "#94a3b8", fontStyle: "italic" }}>No documents uploaded</span>
                                )}
                            </div>
                        </div>

                        {!hasDesignation && (
                            <div style={{
                                background: "#fef2f2",
                                border: "1px solid #fca5a5",
                                borderRadius: 8,
                                padding: "12px 16px",
                                marginTop: 14,
                                display: "flex",
                                alignItems: "center",
                                gap: 12,
                                color: "#991b1b"
                            }}>
                                <ShieldAlert size={22} style={{ flexShrink: 0, color: "#dc2626" }} />
                                <div style={{ fontSize: 13, lineHeight: 1.5 }}>
                                    <strong style={{ display: "block", fontSize: 13.5, marginBottom: 2 }}>Cannot Schedule Interview — No Designation Assigned:</strong>
                                    Candidate <strong>{dossier.application.full_name || dossier.application.first_name}</strong> does not have a Designation / Role assigned in their application profile. An interview cannot be scheduled until a Designation is assigned. Please edit the candidate's application to assign a Designation first.
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            )}

            {applicationId && (
                <div className="round-stepper-container">
                    <div className="round-stepper-title">
                        <CalendarCheck size={16} />
                        <span>Hiring &amp; Interview Progression Pipeline</span>
                    </div>
                    <div className="stepper-steps-wrapper">
                        <div className="stepper-step">
                            <div className={`step-circle ${dossier?.rounds?.written?.is_cleared ? "completed" : roundType === "written" ? "active" : "locked"}`}>
                                {dossier?.rounds?.written?.is_cleared ? <Check size={16} /> : "1"}
                            </div>
                            <div className="step-details">
                                <span className="step-label">Round 1: Written</span>
                                <span className="step-status">
                                    {dossier?.rounds?.written?.evaluation
                                        ? `Result: ${dossier.rounds.written.evaluation.result}`
                                        : dossier?.rounds?.written?.schedule ? "Scheduled" : "Pending Schedule"}
                                </span>
                            </div>
                        </div>
                        <div className="step-divider" />
                        <div className="stepper-step">
                            <div className={`step-circle ${dossier?.rounds?.technical?.is_cleared ? "completed" : roundType === "technical" ? "active" : checkRoundEligible("technical") ? "active" : "locked"}`}>
                                {dossier?.rounds?.technical?.is_cleared ? <Check size={16} /> : checkRoundEligible("technical") ? "2" : <Lock size={14} />}
                            </div>
                            <div className="step-details">
                                <span className="step-label">Round 2: Technical</span>
                                <span className="step-status">
                                    {dossier?.rounds?.technical?.evaluation
                                        ? `Result: ${dossier.rounds.technical.evaluation.result}`
                                        : dossier?.rounds?.technical?.schedule ? "Scheduled" : checkRoundEligible("technical") ? "Ready to Schedule" : "Locked (Req R1 Pass)"}
                                </span>
                            </div>
                        </div>
                        <div className="step-divider" />
                        <div className="stepper-step">
                            <div className={`step-circle ${dossier?.rounds?.final?.evaluation ? "completed" : roundType === "final" ? "active" : checkRoundEligible("final") ? "active" : "locked"}`}>
                                {dossier?.rounds?.final?.evaluation ? <Check size={16} /> : checkRoundEligible("final") ? "3" : <Lock size={14} />}
                            </div>
                            <div className="step-details">
                                <span className="step-label">Round 3: Final</span>
                                <span className="step-status">
                                    {dossier?.rounds?.final?.evaluation
                                        ? `Evaluated (${dossier.rounds.final.evaluation.result})`
                                        : dossier?.rounds?.final?.schedule ? "Scheduled" : checkRoundEligible("final") ? "Ready to Schedule" : "Locked (Req R2 Pass or On Hold)"}
                                </span>
                            </div>
                        </div>
                        <div className="step-divider" />
                        <div className="stepper-step">
                            <div className={`step-circle ${dossier?.approval?.status === "approved" ? "completed" : dossier?.approval?.status === "rejected" ? "rejected" : dossier?.approval?.status === "pending" ? "active" : "locked"}`}>
                                {dossier?.approval?.status === "approved" ? <ShieldCheck size={16} /> : dossier?.approval?.status === "rejected" ? <XCircle size={16} /> : <ShieldAlert size={14} />}
                            </div>
                            <div className="step-details">
                                <span className="step-label">Admin Approval</span>
                                <span className="step-status">{dossier?.approval ? `Status: ${dossier.approval.status?.toUpperCase()}` : "Triggers After R3"}</span>
                            </div>
                        </div>
                        <div className="step-divider" />
                        <div className="stepper-step">
                            <div className={`step-circle ${dossier?.approval?.status === "approved" && dossier?.approval?.loi_sent_at ? "completed" : dossier?.application?.application_status === "hired" ? "completed" : dossier?.approval?.status === "approved" ? "active" : "locked"}`}>
                                {(dossier?.approval?.status === "approved" && dossier?.approval?.loi_sent_at) || dossier?.application?.application_status === "hired"
                                    ? <Check size={16} />
                                    : <FileText size={14} />}
                            </div>
                            <div className="step-details">
                                <span className="step-label">Selection / LOI</span>
                                <span className="step-status">
                                    {dossier?.approval?.loi_sent_at
                                        ? "LOI Sent"
                                        : dossier?.application?.application_status === "hired"
                                            ? "LOI & Docs Dispatched"
                                            : dossier?.approval?.status === "approved"
                                                ? "Approved - Ready to Send"
                                                : "Pending Approval"}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {applicationId && dossier?.application && (
                <div className="candidate-context-banner">
                    <div className="candidate-context-info">
                        <div className="context-pills">
                            <span className="context-tag app">{dossier.application.application_code || `APP-${applicationId}`}</span>
                            <span className="context-tag stage">Stage: {dossier.application.current_stage || "Interview"}</span>
                        </div>
                        <div className="candidate-context-title">
                            <span>{dossier.application.full_name || "Candidate Name"}</span>
                            <span style={{ color: "#94a3b8" }}>&bull;</span>
                            <span style={{ fontSize: 14, fontWeight: 500, color: "#475569" }}>{dossier.application.department?.name || "Department"}</span>
                            <span style={{ color: "#94a3b8" }}>&bull;</span>
                            <span style={{ fontSize: 13, color: "#64748b" }}>CTC Exp: ₹{dossier.application.expected_ctc || "N/A"} LPA</span>
                        </div>
                        <div className="candidate-context-sub">
                            <span>Email: <strong>{dossier.application.email || "—"}</strong></span>
                            <span style={{ margin: "0 8px" }}>&bull;</span>
                            <span>Phone: <strong>{dossier.application.phone || "—"}</strong></span>
                        </div>
                    </div>
                    <div style={{ display: "flex", gap: 10 }}>
                        <button type="button" className="btn-regen" onClick={() => navigateTo("/company/hiring-process/interviews")}>
                            <ArrowLeft size={14} /><span>Back to All Interviews</span>
                        </button>
                    </div>
                </div>
            )}

            <div className="sched-email-banner">
                <Info size={16} color="#0369a1" />
                <span>
                    {roundType === "written"
                        ? <>Round 1 is a <strong>Written Assessment</strong>. No candidate or interviewer email will be sent for this round.</>
                        : <>Upon saving, appointment emails and the uploaded <strong>Job Description</strong> will be sent to the <strong>Candidate</strong> and <strong>Interviewer</strong>.</>}
                </span>
            </div>

            <div className="sched-grid">
                <div className="sched-form-card">
                    <div className="sched-card-header">
                        <div>
                            <h2 className="sched-card-title">
                                {formMode === "reschedule" ? "Reschedule / Edit Interview" : "Schedule Interview Slot"}
                            </h2>
                            <p className="sched-card-subtitle">
                                {formMode === "reschedule"
                                    ? <>Editing schedule <code>{interviewCode || scheduleId}</code> — changes will trigger re-notification</>
                                    : <>Round-wise scheduling linked to <code>interview_schedules</code></>}
                            </p>
                        </div>
                        <span className="mode-badge" style={formMode === "reschedule" ? { background: "#fef3c7", color: "#92400e", borderColor: "#fcd34d" } : {}}>
                            Mode: {formMode === "create" ? "Create Schedule" : "Reschedule / Edit"}
                        </span>
                    </div>

                    {isLoadingSchedule && (
                        <div style={{ padding: "20px 22px", textAlign: "center", color: "#64748b", fontSize: 13 }}>
                            Loading existing schedule data...
                        </div>
                    )}

                    <form onSubmit={handleFormSubmit} className="sched-form">
                        {/* Section 1: Interview Code & Branch (API) */}
                        <div>
                            <div className="form-section-title">1. Interview Code &amp; Branch</div>
                            <div className="form-row">
                                <div className="form-group">
                                    <label className="form-label">Interview Code *</label>
                                    <input
                                        type="text"
                                        className="form-input-text form-input-disabled"
                                        value={interviewCode}
                                        readOnly
                                        disabled
                                        title="Auto-generated — cannot be edited"
                                    />
                                    <span className="form-hint">Auto-generated system code</span>
                                </div>

                                <div className="form-group">
                                    <label className="form-label">Branch *</label>
                                    <select
                                        className={`form-select-control${hasNoBranches ? " form-input-disabled" : ""}`}
                                        value={hasNoBranches ? "0" : branchId}
                                        onChange={(e) => setBranchId(e.target.value)}
                                        required
                                        disabled={isLoadingBranches || hasNoBranches}
                                        title={hasNoBranches ? "No branches created for this company — defaulted to HQ" : undefined}
                                    >
                                        <option value="">
                                            {isLoadingBranches ? "Loading branches..." : "— Select Branch —"}
                                        </option>
                                        <option value="0">HQ — Corporate Headquarters</option>
                                        {branchesList.map((b) => (
                                            <option key={b.id} value={b.id}>
                                                {getBranchLabel(b)}
                                            </option>
                                        ))}
                                    </select>
                                    {hasNoBranches && (
                                        <span className="form-hint" style={{ color: "#64748b" }}>
                                            No branches found for this company — defaulted to HQ
                                        </span>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Section 2 */}
                        <div>
                            <div className="form-section-title">2. Round Selection &amp; Attempt</div>
                            <div className="form-row">
                                <div className="form-group">
                                    <label className="form-label">Round Type *</label>
                                    <select
                                        className="form-select-control"
                                        value={roundType}
                                        onChange={(e) => {
                                            setRoundType(e.target.value);
                                            if (dossier && formMode === "create") {
                                                setAttemptNumber(computeNextAttempt(dossier, e.target.value));
                                            }
                                        }}
                                        required
                                        disabled
                                    >
                                        <option value="written" disabled>
                                            Round 1 — Written Test 
                                        </option>
                                        <option value="technical" disabled={!checkRoundEligible("technical")}>
                                            Round 2 — Technical Round {
                                                isRoundCompleted("technical")
                                                    ? "(Completed / Passed ✓)"
                                                    : dossier?.rounds?.technical?.is_expired
                                                        ? "(Auto-Disabled >24h)"
                                                        : dossier?.rounds?.technical?.evaluation?.result === "fail"
                                                            ? "(Failed)"
                                                            : dossier?.rounds?.technical?.evaluation?.result === "on_hold"
                                                                ? "(On Hold)"
                                                                : dossier?.rounds?.technical?.schedule
                                                                    ? "(Already Scheduled)"
                                                        : (!isRoundCompleted("written") ? "(Locked - Round 1 Pass Required)" : "")
                                            }
                                        </option>
                                        <option value="final" disabled={!checkRoundEligible("final")}>
                                            Round 3 — Final Management Round {
                                                isRoundCompleted("final")
                                                    ? "(Completed / Evaluated ✓)"
                                                    : dossier?.rounds?.final?.is_expired
                                                        ? "(Auto-Disabled >48h)"
                                                        : (!checkRoundEligible("final") ? "(Locked - Round 2 Pass or On Hold Required)" : "")
                                            }
                                        </option>
                                    </select>
                                </div>
                                <div className="form-group">
                                    <label className="form-label">Attempt Number *</label>
                                    <input type="number" min="1" max="10" className="form-input-text form-input-disabled" value={attemptNumber} readOnly disabled title="Auto-calculated — cannot be edited" />
                                    <span className="form-hint">
                                        {formMode === "reschedule" ? "Auto-increased for reschedule of this round" : "Auto-calculated from previous attempts"}
                                    </span>
                                </div>
                            </div>
                        </div>

                        {/* Section 3 */}
                        <div>
                            <div className="form-section-title">3. Interviewer Details (Receives Assignment Email)</div>
                            <div className="form-row">
                                <div className="form-group">
                                    <label className="form-label">Interviewer Full Name *</label>
                                    <input type="text" className="form-input-text" placeholder="e.g. Interviewer Name" value={interviewerName} onChange={(e) => setInterviewerName(e.target.value)} required />
                                </div>
                                <div className="form-group">
                                    <label className="form-label">Interviewer Email Address *</label>
                                    <input type="email" className="form-input-text" placeholder="e.g. interviewer@company.com" value={interviewerEmail} onChange={(e) => setInterviewerEmail(e.target.value)} required />
                                </div>
                            </div>
                            <div style={{ marginTop: 8, display: "flex", alignItems: "center", gap: 6, fontSize: 11.5, color: "#282B80", fontWeight: 600 }}>
                                <Mail size={12} />
                                <span>
                                    {roundType === "written"
                                        ? "Round 1 is handled as an offline assessment; candidate and interviewer emails are not sent."
                                        : "Candidate and interviewer will receive appointment emails when this round is scheduled."}
                                </span>
                            </div>
                        </div>

                        {/* Section 4 */}
                        <div>
                            <div className="form-section-title">4. Schedule Date, Time &amp; Duration</div>
                            <InterviewDateTimePicker
                                dateValue={scheduleDate}
                                timeValue={scheduleTime}
                                onDateChange={setScheduleDate}
                                onTimeChange={setScheduleTime}
                                dateLabel="Date *"
                                timeLabel="Start Time *"
                            />
                            {roundType !== "written" && (
                                <div style={{ display: "flex", alignItems: "center", gap: 12, marginTop: 12, flexWrap: "wrap" }}>
                                    <label className="form-label" style={{ whiteSpace: "nowrap" }}>Duration:</label>
                                    {[30, 45, 60, 90].map((mins) => (
                                        <button
                                            key={mins}
                                            type="button"
                                            onClick={() => setDurationMinutes(mins)}
                                            style={{
                                                padding: "5px 12px",
                                                borderRadius: 6,
                                                fontSize: 12,
                                                fontWeight: 600,
                                                border: durationMinutes === mins ? "2px solid #282B80" : "1px solid #cbd5e1",
                                                background: durationMinutes === mins ? "#eeeeff" : "#ffffff",
                                                color: durationMinutes === mins ? "#282B80" : "#475569",
                                                cursor: "pointer",
                                            }}
                                        >
                                            {mins}m
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>

                        {/* Section 5 */}
                        <div>
                            <div className="form-section-title">5. Meeting Mode &amp; Venue</div>
                            <div className="mode-toggle-group">
                                <button type="button" className={`mode-toggle-btn ${meetingType === "online" ? "active" : ""}`} onClick={() => handleMeetingTypeChange("online")}>
                                    <Video size={14} /><span>Online (Video)</span>
                                </button>
                                <button type="button" className={`mode-toggle-btn ${meetingType === "in_person" ? "active" : ""}`} onClick={() => handleMeetingTypeChange("in_person")}>
                                    <Building size={14} /><span>In-Person</span>
                                </button>
                                <button type="button" className={`mode-toggle-btn ${meetingType === "telephonic" ? "active" : ""}`} onClick={() => handleMeetingTypeChange("telephonic")}>
                                    <Phone size={14} /><span>Telephonic</span>
                                </button>
                            </div>
                            {meetingType === "online" ? (
                                <div className="form-group" style={{ marginTop: 12 }}>
                                    <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: 8 }}>
                                        <label className="form-label" htmlFor="video-meeting-link">Video Meeting Link *</label>
                                        <a href="https://meet.google.com/new" target="_blank" rel="noopener noreferrer" className="btn-regen" style={{ textDecoration: "none", padding: "4px 10px", fontSize: 11 }}>
                                            <Video size={12} /><span>Create Google Meet</span>
                                        </a>
                                    </div>
                                    <input id="video-meeting-link" type="url" className="form-input-text" value={meetingLink} onChange={(e) => setMeetingLink(e.target.value)} placeholder="Paste real link: https://meet.google.com/abc-defg-hij" required={meetingType === "online"} />
                                    <span className="form-hint">Open “Create Google Meet”, copy the real link, then paste it here.</span>
                                </div>
                            ) : (
                                <div className="form-group" style={{ marginTop: 12 }}>
                                    <label className="form-label">Venue / Location Details{meetingType === "in_person" ? " *" : ""}</label>
                                    <input type="text" className="form-input-text" value={location} onChange={(e) => setLocation(e.target.value)} placeholder="e.g. Noida Office, 3rd Floor Conference Room B" required={meetingType === "in_person"} />
                                </div>
                            )}
                        </div>

                        {/* Section 6 */}
                        <div>
                            <div className="form-section-title">6. Job Description Upload</div>
                            <div className="form-group">
                                <label className="form-label">Job Description (optional)</label>
                                <div className="assessment-upload-area">
                                    <input ref={assessmentInputRef} type="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.zip,.rar" onChange={handleAssessmentFileChange} className="assessment-file-input" id="assessment-file-input" />
                                    {!assessmentFileName ? (
                                        <label htmlFor="assessment-file-input" className="assessment-upload-label">
                                            <Upload size={18} />
                                            <span>Click to upload job description</span>
                                            <span className="assessment-upload-hint">PDF, DOC, XLS, PPT, ZIP (max recommended 10MB)</span>
                                        </label>
                                    ) : (
                                        <div className="assessment-file-selected">
                                            <div className="assessment-file-info">
                                                <FileText size={16} color="#282B80" />
                                                <span className="assessment-file-name">{assessmentFileName}</span>
                                            </div>
                                            <button type="button" className="assessment-file-remove" onClick={clearAssessmentFile} title="Remove file">
                                                <X size={14} />
                                            </button>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Section 7 */}
                        <div className="form-group">
                            <label className="form-label">Interview Instructions &amp; Remarks</label>
                            <textarea rows={2} className="form-textarea-control" value={remarks} onChange={(e) => setRemarks(e.target.value)} placeholder="Candidate focus areas, panel notes..." />
                        </div>

                        {formMode === "reschedule" && (
                            <div className="form-group">
                                <label className="form-label" style={{ color: "#b45309" }}>
                                    <CalendarSync size={13} style={{ marginRight: 4, verticalAlign: "middle" }} />
                                    Reschedule Reason *
                                </label>
                                <textarea rows={3} className="form-textarea-control" value={rescheduleReason} onChange={(e) => setRescheduleReason(e.target.value)} placeholder="Provide reason for rescheduling..." required style={{ borderColor: "#fbbf24" }} />
                            </div>
                        )}

                        <div style={{ display: "flex", justifyContent: "flex-end", gap: 12, paddingTop: 10, borderTop: "1px solid #e2e8f0", flexWrap: "wrap" }}>
                            {formMode === "reschedule" && (
                                <button
                                    type="button"
                                    className="btn-regen"
                                    onClick={() => {
                                        setFormMode("create");
                                        setScheduleId(null);
                                        setRescheduleReason("");
                                        loadNextCode();
                                        setAttemptNumber(dossier ? computeNextAttempt(dossier, roundType) : 1);
                                        setInterviewerId("");
                                        setInterviewerName("");
                                        setInterviewerEmail("");
                                    }}
                                >
                                    <RotateCcw size={14} /><span>Switch to New Schedule</span>
                                </button>
                            )}
                            {formMode === "create" && applicationId && dossier?.rounds?.written?.is_expired && (
                                <div style={{ width: "100%", background: "#fef2f2", border: "1px solid #fecaca", color: "#b91c1c", padding: "12px 16px", borderRadius: 8, fontSize: 13, marginBottom: 8 }}>
                                    <strong>Round 1 Auto-Disabled:</strong> The 48-hour deadline passed. No further actions are allowed for this candidate.
                                </div>
                            )}
                            {formMode === "create" && applicationId && dossier && !dossier.rounds?.written?.is_expired && !isRoundCompleted("written") && (
                                <div style={{ width: "100%", background: "#fffbeb", border: "1px solid #fde68a", color: "#92400e", padding: "12px 16px", borderRadius: 8, fontSize: 13, marginBottom: 8 }}>
                                    <strong>⚠️ Round 1 Not Completed:</strong> Candidate must complete and pass Round 1 (Written Assessment) before scheduling Round 2 (Technical) or Round 3 (Final). Round 1 is auto-scheduled directly by clicking <strong>"Schedule Interview"</strong> on the candidate's application in the Applications module.
                                </div>
                            )}
                            {formMode === "create" && dossier?.rounds?.[roundType]?.is_expired && roundType !== "written" && (
                                <div style={{ width: "100%", background: "#fef2f2", border: "1px solid #fecaca", color: "#b91c1c", padding: "12px 16px", borderRadius: 8, fontSize: 13, marginBottom: 8 }}>
                                    <strong>Round Auto-Disabled:</strong> The {["technical", "final"].includes(roundType) ? "24" : "48"}-hour deadline passed. No further actions are allowed for this candidate.
                                </div>
                            )}
                            <button
                                type="submit"
                                className="interviews-add-button"
                                disabled={
                                    isSubmitting ||
                                    Boolean(selectedScheduleExpired) ||
                                    Boolean(selectedScheduleCannotBeRescheduled) ||
                                    Boolean(applicationId && !hasDesignation) ||
                                    Boolean(formMode === "create" && applicationId && !isRoundCompleted("written")) ||
                                    Boolean(formMode === "create" && !checkRoundEligible(roundType))
                                }
                                style={
                                    (applicationId && !hasDesignation)
                                    || Boolean(selectedScheduleExpired)
                                    || Boolean(selectedScheduleCannotBeRescheduled)
                                    || (formMode === "create" && applicationId && !isRoundCompleted("written"))
                                    || Boolean(formMode === "create" && !checkRoundEligible(roundType))
                                        ? { opacity: 0.6, cursor: "not-allowed", background: "#94a3b8" }
                                        : {}
                                }
                            >
                                {formMode === "reschedule" ? (
                                    <><CalendarSync size={16} /><span>{isSubmitting ? "Updating..." : "Update & Reschedule Interview"}</span></>
                                ) : (
                                    <><CalendarPlus size={16} /><span>{
                                        isSubmitting
                                            ? "Saving..."
                                            : applicationId && !hasDesignation
                                            ? "Designation Required to Schedule"
                                            : formMode === "create" && applicationId && !isRoundCompleted("written")
                                            ? "Round 1 Pass Required"
                                            : `Save Schedule for Round ${roundType === "technical" ? "2 (Technical)" : "3 (Final)"}`
                                    }</span></>
                                )}
                            </button>
                        </div>
                    </form>
                </div>

                <div className="sched-right-column">
                    <div className="dossier-card">
                        <div className="dossier-header">
                            <span className="dossier-title">
                                <FileSpreadsheet size={16} color="#282B80" />
                                Candidate Evaluation Dossier
                            </span>
                            <span style={{ fontSize: 11, fontWeight: 700, color: "#64748b" }}>
                                {dossier?.all_schedules?.length || 0} Scheduled
                            </span>
                        </div>
                        <div className="dossier-body">
                            {!applicationId && (
                                <div style={{ textAlign: "center", padding: "20px 0", color: "#94a3b8", fontSize: 13 }}>
                                    Select an application above to view dossier
                                </div>
                            )}
                            {isLoadingDossier && (
                                <div style={{ textAlign: "center", padding: "20px 0", color: "#64748b", fontSize: 13 }}>Loading dossier...</div>
                            )}
                            {applicationId && !isLoadingDossier && (
                                <>
                                    {dossier?.application && (
                                        <div style={{ background: "#f0f9ff", border: "1px solid #bae6fd", borderRadius: 10, padding: 12, marginBottom: 4 }}>
                                            <div style={{ fontSize: 12, fontWeight: 700, color: "#0c4a6e", marginBottom: 6 }}>{dossier.application.full_name}</div>
                                            <div style={{ display: "flex", flexWrap: "wrap", gap: "4px 16px", fontSize: 11.5, color: "#475569" }}>
                                                {dossier.application.email && <span><Mail size={11} style={{ verticalAlign: "middle", marginRight: 3 }} />{dossier.application.email}</span>}
                                                {dossier.application.phone && <span><Phone size={11} style={{ verticalAlign: "middle", marginRight: 3 }} />{dossier.application.phone}</span>}
                                            </div>
                                            {(dossier.application.resume_path || dossier.documents?.resume_path) && (
                                                <div style={{ marginTop: 6 }}>
                                                    <a href={getDocumentUrl(dossier.application.resume_path || dossier.documents?.resume_path)} target="_blank" rel="noopener noreferrer" style={{ fontSize: 11, color: "#282B80", fontWeight: 600, display: "inline-flex", alignItems: "center", gap: 4, textDecoration: "none" }}>
                                                        <FileText size={12} /> View Resume <ExternalLink size={10} />
                                                    </a>
                                                </div>
                                            )}
                                        </div>
                                    )}
                                    <div className="round-summary-item">
                                        <div className="round-summary-header">
                                            <span className="round-summary-name">1. Written Assessment</span>
                                            {dossier?.rounds?.written?.evaluation ? (
                                                <span className={`result-pill ${dossier.rounds.written.evaluation.result}`}>{dossier.rounds.written.evaluation.result}</span>
                                            ) : dossier?.rounds?.written?.is_expired ? (
                                                <span className="result-pill fail" style={{ background: "#fef2f2", color: "#dc2626", border: "1px solid #fecaca" }}>Auto-Disabled (&gt;48h)</span>
                                            ) : (
                                                <span className="result-pill pending">Pending</span>
                                            )}
                                        </div>
                                        <span className="round-summary-meta">Score: {dossier?.rounds?.written?.evaluation?.score ? `${dossier.rounds.written.evaluation.score}` : "Not evaluated yet"}</span>
                                        {dossier?.rounds?.written?.is_expired && !dossier?.rounds?.written?.evaluation && (
                                            <span style={{ fontSize: 11, color: "#dc2626", marginTop: 2, display: "block" }}>Slot expired (&gt;48h unevaluated) — all actions disabled</span>
                                        )}
                                    </div>
                                    <div className="round-summary-item">
                                        <div className="round-summary-header">
                                            <span className="round-summary-name">2. Technical &amp; Domain</span>
                                            {dossier?.rounds?.technical?.evaluation ? (
                                                <span className={`result-pill ${dossier.rounds.technical.evaluation.result}`}>{dossier.rounds.technical.evaluation.result}</span>
                                            ) : dossier?.rounds?.technical?.is_expired ? (
                                                <span className="result-pill fail" style={{ background: "#fef2f2", color: "#dc2626", border: "1px solid #fecaca" }}>Auto-Disabled (&gt;24h)</span>
                                            ) : (
                                                <span className="result-pill pending">{checkRoundEligible("technical") ? "Ready to Schedule" : "Locked"}</span>
                                            )}
                                        </div>
                                        <span className="round-summary-meta">Score: {dossier?.rounds?.technical?.evaluation?.score ? `${dossier.rounds.technical.evaluation.score}` : "Not evaluated yet"}</span>
                                        {dossier?.rounds?.technical?.is_expired && !dossier?.rounds?.technical?.evaluation && (
                                            <span style={{ fontSize: 11, color: "#dc2626", marginTop: 2, display: "block" }}>Slot expired (&gt;24h unevaluated) — all actions disabled</span>
                                        )}
                                    </div>
                                    <div className="round-summary-item">
                                        <div className="round-summary-header">
                                            <span className="round-summary-name">3. Final Management</span>
                                            {dossier?.rounds?.final?.evaluation ? (
                                                <span className={`result-pill ${dossier.rounds.final.evaluation.result}`}>{dossier.rounds.final.evaluation.result}</span>
                                            ) : dossier?.rounds?.final?.is_expired ? (
                                                <span className="result-pill fail" style={{ background: "#fef2f2", color: "#dc2626", border: "1px solid #fecaca" }}>Auto-Disabled (&gt;48h)</span>
                                            ) : (
                                                <span className="result-pill pending">{checkRoundEligible("final") ? "Ready to Schedule" : "Locked"}</span>
                                            )}
                                        </div>
                                        <span className="round-summary-meta">{dossier?.rounds?.final?.evaluation ? "Evaluated & Dispatched to Company Admin" : "Not conducted yet"}</span>
                                        {dossier?.rounds?.final?.is_expired && !dossier?.rounds?.final?.evaluation && (
                                            <span style={{ fontSize: 11, color: "#dc2626", marginTop: 2, display: "block" }}>Slot expired (&gt;48h unevaluated) — all actions disabled</span>
                                        )}
                                    </div>
                                    {dossier?.approval && (
                                        <div style={{ background: "#eeeeff", border: "1px solid #d3d4f1", borderRadius: 10, padding: 12 }}>
                                            <div style={{ fontSize: 12, fontWeight: 700, color: "#282B80", display: "flex", justifyContent: "space-between" }}>
                                                <span>Company Admin Permission:</span>
                                                <span style={{ textTransform: "uppercase" }}>{dossier.approval.status}</span>
                                            </div>
                                            <p style={{ fontSize: 11.5, color: "#475569", margin: "6px 0 0" }}>
                                                Proposed CTC: ₹{Number(dossier.approval.proposed_ctc).toLocaleString()} | Joining: {dossier.approval.proposed_joining_date || "TBD"}
                                            </p>
                                        </div>
                                    )}
                                </>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
