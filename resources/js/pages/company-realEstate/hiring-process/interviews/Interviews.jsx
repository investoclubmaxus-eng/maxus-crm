import React, { useEffect, useState, useRef } from "react";
import {
    AlertTriangle,
    Calendar,
    CalendarCheck,
    CalendarPlus,
    CalendarSync,
    Check,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Download,
    Eye,
    FileSpreadsheet,
    FileText,
    Filter,
    FolderTree,
    GitBranch,
    GraduationCap,
    History,
    Loader2,
    Mail,
    MapPin,
    PauseCircle,
    Phone,
    Plus,
    RotateCcw,
    Search,
    Send,
    ShieldAlert,
    ShieldCheck,
    Tag,
    UserCheck,
    Video,
    X,
    XCircle,
} from "lucide-react";

import api from "../../../../services/api";
import sweetAlert from "../../../../utils/sweetAlert";
import InterviewDateTimePicker from "./InterviewDateTimePicker";
import "./Interviews.css";

const PAGE_SIZE = 15;
const HR_RATING_POINTS = { 1: 1.4, 2: 1.7, 3: 2.0 };
const HR_RATING_LABELS = { 1: "Average", 2: "Good", 3: "Excellent" };
const INTERVIEW_EVALUATION_ROUNDS = [
    { type: "written", label: "Round 1", name: "HR Evaluation" },
    { type: "technical", label: "Round 2", name: "Technical Evaluation" },
    { type: "final", label: "Round 3", name: "Management Evaluation" },
];

const getScheduleDeadlineHours = (schedule) =>
    schedule?.round_type === "technical" || schedule?.round_type === "final" ? 24 : 48;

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

const getScheduleExpiresAt = (schedule) => {
    if (schedule?.expires_at) {
        return new Date(schedule.expires_at);
    }

    const deadlineHours = getScheduleDeadlineHours(schedule);
    const deadlineBase = schedule?.scheduled_at;

    return deadlineBase
        ? new Date(new Date(deadlineBase).getTime() + deadlineHours * 60 * 60 * 1000)
        : null;
};

/**
 * Interview evaluation forms open at their scheduled interview time.
 */
const canOpenRoundEvaluation = (schedule, roundType, roundLabel) => {
    if (!schedule || schedule.round_type !== roundType) {
        return { allowed: true, message: null };
    }

    if (!schedule.scheduled_at) {
        return {
            allowed: false,
            message: `Interview is not scheduled yet. The ${roundLabel} evaluation form cannot be opened.`,
        };
    }

    const scheduledTime = new Date(schedule.scheduled_at).getTime();
    if (!Number.isFinite(scheduledTime)) {
        return {
            allowed: false,
            message: "Invalid interview schedule time.",
        };
    }

    const now = Date.now();

    if (now < scheduledTime) {
        const formatted = formatDate(schedule.scheduled_at);
        return {
            allowed: false,
            message: `The ${roundLabel} evaluation form will open only at the scheduled interview time.\n\nInterview time: ${formatted}\n\nPlease try again after this time.`,
        };
    }

    return { allowed: true, message: null };
};

const canOpenTechnicalEvaluation = (schedule) =>
    canOpenRoundEvaluation(schedule, "technical", "Technical");

const canOpenManagementEvaluation = (schedule) =>
    canOpenRoundEvaluation(schedule, "final", "Management");

const getEvaluationRoundLabel = (roundType) => {
    if (roundType === "written") {
        return "HR";
    }

    if (roundType === "technical") {
        return "Technical";
    }

    return "Management";
};

const getRoundResultLabel = (result) => {
    if (result === "pass") {
        return "Pass";
    }

    if (result === "on_hold") {
        return "On Hold";
    }

    if (result === "awaited") {
        return "Awaited";
    }

    if (result === "fail" || result === "reject") {
        return "Fail";
    }

    return null;
};

const getCandidateProgressSummary = (candidate) => {
    const finalSchedule = candidate.rounds?.final;
    const finalEvaluation = finalSchedule?.latest_evaluation;
    const finalResult = getRoundResultLabel(finalEvaluation?.result)
        || getRoundResultLabel(finalSchedule?.round_status);

    if (finalResult) {
        return {
            type: finalResult === "Pass"
                ? "pass"
                : finalResult === "Fail"
                    ? "fail"
                    : finalResult === "Awaited"
                        ? "awaited"
                        : "on_hold",
            round: "Round 3",
            value: finalResult,
        };
    }

    for (const [roundType, roundLabel] of [
        ["technical", "Round 2"],
        ["written", "Round 1"],
    ]) {
        const evaluation = candidate.rounds?.[roundType]?.latest_evaluation;

        if (!evaluation) {
            continue;
        }

        const score = Number(evaluation.score);
        if (
            evaluation.score !== null
            && evaluation.score !== undefined
            && evaluation.score !== ""
            && Number.isFinite(score)
        ) {
            return {
                type: "score",
                round: "Score:",
                value: score.toFixed(1),
            };
        }

        const result = getRoundResultLabel(evaluation.result);
        if (result) {
            return {
                type: result === "Pass" ? "pass" : result === "Fail" ? "fail" : "on_hold",
                round: `${roundLabel} result`,
                value: result,
            };
        }
    }

    return {
        type: "empty",
        round: "Evaluation",
        value: "Not evaluated",
    };
};

const isRoundEvaluated = (schedule) => Boolean(
    schedule?.latest_evaluation || getRoundResultLabel(schedule?.round_status)
);

const hasUnevaluatedScheduledRound = (candidate) => {
    const scheduledRounds = [
        candidate?.rounds?.written,
        candidate?.rounds?.technical,
        candidate?.rounds?.final,
    ].filter(Boolean);

    if (scheduledRounds.length === 0) {
        return true;
    }

    return scheduledRounds.some((schedule) => !isRoundEvaluated(schedule));
};

const getCandidateLoiStatus = (finalSchedule) => {
    const finalResult = getRoundResultLabel(finalSchedule?.latest_evaluation?.result)
        || getRoundResultLabel(finalSchedule?.round_status);

    if (finalResult !== "Pass" && finalResult !== "On Hold" && finalResult !== "Awaited") {
        return null;
    }

    const approval = finalSchedule?.latest_loi_approval;

    if (approval?.loi_sent_at) {
        return { label: "LOI", description: "LOI Sent", state: "sent", icon: "📩" };
    }

    if (approval?.status === "pending") {
        return { label: "LOI", description: "LOI Pending", state: "pending", icon: "⏳" };
    }

    if (approval?.status === "rejected") {
        return { label: "LOI", description: "LOI Rejected", state: "rejected", icon: "❌" };
    }

    if (approval?.status === "approved") {
        return { label: "LOI", description: "LOI Approved", state: "approved", icon: "✅" };
    }

    return { label: "LOI", description: "LOI Awaited", state: "awaited", icon: "🕒" };
};

export default function Interviews({ navigateTo, company }) {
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

    const [schedules, setSchedules] = useState([]);
    const [stats, setStats] = useState({
        total: 0,
        scheduled: 0,
        completed: 0,
        written_rounds: 0,
        technical_rounds: 0,
        final_rounds: 0,
        pending_approvals: 0,
    });

    const [isLoading, setIsLoading] = useState(true);
    const [search, setSearch] = useState("");
    const [debouncedSearch, setDebouncedSearch] = useState("");
    const [roundFilter, setRoundFilter] = useState("all");
    const [statusFilter, setStatusFilter] = useState("all");
    const [roundStatusFilter, setRoundStatusFilter] = useState("all");
    const [pendingApprovalOnly, setPendingApprovalOnly] = useState(false);
    const [currentPage, setCurrentPage] = useState(1);
    const [pagination, setPagination] = useState({
        current_page: 1,
        last_page: 1,
        total: 0,
    });

    // Details Modal State
    const [detailModalOpen, setDetailModalOpen] = useState(false);
    const [selectedDetailSchedule, setSelectedDetailSchedule] = useState(null);
    const [isLoadingDetail, setIsLoadingDetail] = useState(false);
    const [detailLoadError, setDetailLoadError] = useState("");

    // Evaluation Modal State
    const [evalModalOpen, setEvalModalOpen] = useState(false);
    const [evalTargetSchedule, setEvalTargetSchedule] = useState(null);
    const [evalScore, setEvalScore] = useState("");
    const [evalResult, setEvalResult] = useState("pass");
    const [evalRoundStatus, setEvalRoundStatus] = useState("pass");
    const [evalFeedback, setEvalFeedback] = useState("");
    const [hrEvalQuestions, setHrEvalQuestions] = useState([]);
    const [hrEvalAnswers, setHrEvalAnswers] = useState({});
    const [hrEvaluationSubmitted, setHrEvaluationSubmitted] = useState(false);
    const [hrRatingValidationVisible, setHrRatingValidationVisible] = useState(false);
    const [hrRemarksValidationVisible, setHrRemarksValidationVisible] = useState(false);
    const [isLoadingHrEvaluation, setIsLoadingHrEvaluation] = useState(false);
    const [proposedCtc, setProposedCtc] = useState("");
    const [proposedJoiningDate, setProposedJoiningDate] = useState("");
    const [isSubmittingEval, setIsSubmittingEval] = useState(false);
    const hrRemarksRefs = useRef({});
    const hrRatingRefs = useRef({});

    // Round 3 Management Evaluation State
    const [mgmtEvalData, setMgmtEvalData] = useState(null);
    const [isLoadingMgmtEvaluation, setIsLoadingMgmtEvaluation] = useState(false);
    const [mgmtRemarks, setMgmtRemarks] = useState("");

    // LOI Permission Request Modal State
    const [loiModalOpen, setLoiModalOpen] = useState(false);
    const [loiTargetSchedule, setLoiTargetSchedule] = useState(null);
    const [loiCandidateData, setLoiCandidateData] = useState(null);
    const [loiPreviousApprovals, setLoiPreviousApprovals] = useState([]);
    const [isLoadingLoiModal, setIsLoadingLoiModal] = useState(false);
    const [loiProposedCtc, setLoiProposedCtc] = useState("");
    const [loiStipendAmount, setLoiStipendAmount] = useState("");
    const [loiStipendPeriod, setLoiStipendPeriod] = useState("month");
    const [loiInternshipDuration, setLoiInternshipDuration] = useState("");
    const [loiReportingManager, setLoiReportingManager] = useState("");
    const [loiJoiningDate, setLoiJoiningDate] = useState("");
    const [showLoiDatePicker, setShowLoiDatePicker] = useState(false);
    const [loiCalendarMonth, setLoiCalendarMonth] = useState(() => {
        const date = new Date();
        return new Date(date.getFullYear(), date.getMonth(), 1);
    });
    const [loiCompensationDetails, setLoiCompensationDetails] = useState("");
    const [loiRequestRemarks, setLoiRequestRemarks] = useState("");
    const [isSubmittingLoi, setIsSubmittingLoi] = useState(false);
    const isInternLoi = String(loiCandidateData?.candidate?.employment_type || "").toLowerCase().includes("intern");

    // Final LOI Preview & Send Modal State
    const [loiPreviewModalOpen, setLoiPreviewModalOpen] = useState(false);
    const [loiPreviewData, setLoiPreviewData] = useState(null);
    const [loiPreviewContext, setLoiPreviewContext] = useState(null);
    const [isLoadingLoiPreview, setIsLoadingLoiPreview] = useState(false);
    const [isSendingLoi, setIsSendingLoi] = useState(false);

    // LOI History & Document Verification Modal State
    const [loiHistoryModalOpen, setLoiHistoryModalOpen] = useState(false);
    const [loiHistoryData, setLoiHistoryData] = useState(null);
    const [loiHistoryTarget, setLoiHistoryTarget] = useState(null);
    const [isLoadingLoiHistory, setIsLoadingLoiHistory] = useState(false);
    const [verifyingDocId, setVerifyingDocId] = useState(null);

    // Reschedule Modal State
    const [reschedModalOpen, setReschedModalOpen] = useState(false);
    const [reschedTargetSchedule, setReschedTargetSchedule] = useState(null);
    const [reschedDate, setReschedDate] = useState("");
    const [reschedTime, setReschedTime] = useState("");
    const [reschedDuration, setReschedDuration] = useState(45);
    const [reschedMeetingType, setReschedMeetingType] = useState("online");
    const [reschedMeetingLink, setReschedMeetingLink] = useState("");
    const [reschedInterviewerName, setReschedInterviewerName] = useState("");
    const [reschedInterviewerEmail, setReschedInterviewerEmail] = useState("");
    const [reschedReason, setReschedReason] = useState("");
    const [isSubmittingResched, setIsSubmittingResched] = useState(false);
    const [currentTime, setCurrentTime] = useState(Date.now());

    useEffect(() => {
        const timer = window.setInterval(() => setCurrentTime(Date.now()), 60 * 1000);
        return () => window.clearInterval(timer);
    }, []);

    // Search debounce
    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedSearch(search);
            setCurrentPage(1);
        }, 300);
        return () => clearTimeout(timer);
    }, [search]);

    // Per-round SLA countdown calculator.
    const calculateTimeLeft = (schedule) => {
        if (!schedule) return { text: "N/A", type: "pending", isExpired: false, label: "Pending" };

        const latestResult = schedule.latest_evaluation?.result;
        const roundStatus = schedule.round_status || (
            latestResult === "pass"
                ? "pass"
                : latestResult === "fail"
                    ? "reject"
                    : latestResult === "on_hold"
                        ? "on_hold"
                        : latestResult === "awaited"
                            ? "awaited"
                        : "pending"
        );
        if (roundStatus === "pass") {
            return { text: "Passed (Cleared)", type: "cleared", isExpired: false, label: "Pass" };
        }
        if (roundStatus === "reject" || roundStatus === "fail") {
            return { text: "Rejected", type: "rejected", isExpired: false, label: "Reject" };
        }
        if (roundStatus === "on_hold") {
            return { text: "On Hold", type: "warning", isExpired: false, label: "On Hold" };
        }
        if (roundStatus === "awaited") {
            return { text: "Awaited", type: "awaited", isExpired: false, label: "Awaited" };
        }
        if (schedule.is_expired || schedule.status === "expired" || roundStatus === "expired") {
            return { text: "0h left (Auto-Disabled)", type: "expired", isExpired: true, label: "Expired" };
        }

        if (!schedule.scheduled_at) {
            return { text: "Not Scheduled", type: "pending", isExpired: false, label: "Pending" };
        }

        const expiresTime = getScheduleExpiresAt(schedule)?.getTime();
        if (!Number.isFinite(expiresTime)) {
            return { text: "N/A", type: "pending", isExpired: false, label: "Pending" };
        }
        const nowTime = currentTime;
        const diffMs = expiresTime - nowTime;

        if (diffMs <= 0) {
            return { text: "0h left (Auto-Disabled)", type: "expired", isExpired: true, label: "Expired" };
        }

        const diffHours = Math.floor(diffMs / (1000 * 60 * 60));
        const diffMinutes = Math.floor((diffMs % (1000 * 60 * 60)) / (1000 * 60));

        if (diffHours < 12) {
            return {
                text: `${diffHours}h ${diffMinutes}m left`,
                type: "warning",
                isExpired: false,
                label: "Pending",
            };
        }

        return {
            text: `${diffHours}h ${diffMinutes}m left`,
            type: "active",
            isExpired: false,
            label: "Pending",
        };
    };

    // Open Details Modal with fresh database fetch
    const handleOpenDetails = async (row) => {
        setSelectedDetailSchedule(row);
        setDetailModalOpen(true);
        setDetailLoadError("");
        try {
            setIsLoadingDetail(true);
            const res = await api.get(`/company/hiring-process/interviews/${row.id}`, {
                headers: getCompanyHeaders(),
            });
            if (!res.data?.success || !res.data?.data) {
                throw new Error("The interview details response was incomplete.");
            }
            setSelectedDetailSchedule(res.data.data);
        } catch (err) {
            console.warn("Could not load full schedule details:", err);
            setDetailLoadError("Unable to load interview and evaluation details. Please close and reopen this window to try again.");
        } finally {
            setIsLoadingDetail(false);
        }
    };

    // Load data
    const loadSchedules = async (
        page = 1,
        searchQuery = debouncedSearch,
        round = roundFilter,
        status = statusFilter,
        rStatus = roundStatusFilter
    ) => {
        setIsLoading(true);
        try {
            const params = {
                page,
                per_page: PAGE_SIZE,
            };
            if (searchQuery.trim()) params.search = searchQuery.trim();
            if (round !== "all") params.round_type = round;
            if (status !== "all") params.status = status;
            if (rStatus !== "all") params.round_status = rStatus;
            if (pendingApprovalOnly) params.pending_approval = 1;

            const res = await api.get("/company/hiring-process/interviews", {
                params,
                headers: getCompanyHeaders(),
            });

            if (res.data?.success) {
                setSchedules(res.data.data || []);
                if (res.data.stats) setStats(res.data.stats);
                if (res.data.pagination) setPagination(res.data.pagination);
            }
        } catch (err) {
            console.error("Failed loading interviews:", err);
            sweetAlert.error("Failed to load interview schedules.");
        } finally {
            setIsLoading(false);
        }
    };

    useEffect(() => {
        loadSchedules(currentPage, debouncedSearch, roundFilter, statusFilter, roundStatusFilter);
    }, [currentPage, debouncedSearch, roundFilter, statusFilter, roundStatusFilter, pendingApprovalOnly, activeCompany?.id]);

    const handleStatsCardFilter = (filter) => {
        setCurrentPage(1);
        setStatusFilter("all");
        setRoundStatusFilter("all");

        if (filter === "all") {
            setRoundFilter("all");
            setPendingApprovalOnly(false);
            setSearch("");
            return;
        }

        if (filter === "pending_approval") {
            setRoundFilter("final");
            setPendingApprovalOnly(true);
            return;
        }

        setRoundFilter(filter);
        setPendingApprovalOnly(false);
    };

    // Open Evaluation Modal
    const handleOpenEvaluate = async (schedule) => {
        if (calculateTimeLeft(schedule).isExpired) {
            return;
        }

        const timeCheck = canOpenRoundEvaluation(
            schedule,
            schedule.round_type,
            getEvaluationRoundLabel(schedule.round_type)
        );
        if (!timeCheck.allowed) {
            sweetAlert.warning(timeCheck.message);
            return;
        }

        // ========== TECHNICAL ROUND TIME GATE ==========
        if (schedule.round_type === "technical") {
            if (schedule.technical_evaluation_url) {
                window.open(schedule.technical_evaluation_url, "_blank", "noopener,noreferrer");
            } else {
                sweetAlert.error("The Technical evaluation is already submitted or no longer available.");
            }
            return;
        }
        // ===============================================

        if (schedule.round_type === "written") {
            setEvalTargetSchedule(schedule);
            setHrEvalQuestions([]);
            setHrEvalAnswers({});
            setHrEvaluationSubmitted(false);
            setHrRatingValidationVisible(false);
            setHrRemarksValidationVisible(false);
            hrRemarksRefs.current = {};
            hrRatingRefs.current = {};
            setIsLoadingHrEvaluation(true);
            setEvalModalOpen(true);

            try {
                const res = await api.get(
                    `/company/hiring-process/interviews/${schedule.id}/hr-evaluation`,
                    { headers: getCompanyHeaders() }
                );
                const data = res.data?.data || {};
                const existingAnswers = data.round?.answers || [];

                setHrEvalQuestions(data.questions || []);
                setHrEvalAnswers(
                    existingAnswers.reduce((answers, answer) => {
                        answers[answer.question_id] = {
                            rating: answer.rating,
                            remarks: answer.answer || "",
                        };
                        return answers;
                    }, {})
                );
                setHrEvaluationSubmitted(Boolean(data.round?.submitted_at));
            } catch (err) {
                setEvalModalOpen(false);
                sweetAlert.error(
                    err.response?.data?.message || "Failed to load HR evaluation questions."
                );
            } finally {
                setIsLoadingHrEvaluation(false);
            }

            return;
        }

        if (schedule.round_type === "final") {
            setEvalTargetSchedule(schedule);
            setMgmtEvalData(null);
            setMgmtRemarks("");
            setIsLoadingMgmtEvaluation(true);
            setEvalModalOpen(true);

            try {
                const res = await api.get(
                    `/company/hiring-process/interviews/${schedule.id}/management-evaluation`,
                    { headers: getCompanyHeaders() }
                );
                const data = res.data?.data || {};
                setMgmtEvalData(data);
                const mgmt = data.management_evaluation || {};
                setMgmtRemarks(mgmt.remarks || "");
            } catch (err) {
                setEvalModalOpen(false);
                sweetAlert.error(
                    err.response?.data?.message || "Failed to load Round 3 Management evaluation."
                );
            } finally {
                setIsLoadingMgmtEvaluation(false);
            }

            return;
        }

        setEvalTargetSchedule(schedule);
        setEvalScore(schedule.latest_evaluation?.score || "");
        setEvalResult(schedule.latest_evaluation?.result || "pass");
        setEvalRoundStatus(
            schedule.round_status === "reject"
                ? "reject"
                : schedule.round_status === "pass"
                    ? "pass"
                    : "pending"
        );
        setEvalFeedback(schedule.latest_evaluation?.feedback || "");
        setProposedCtc(schedule.application?.expected_ctc || "");
        setProposedJoiningDate("");
        setEvalModalOpen(true);
    };

    const handleSubmitHrEvaluation = async (e) => {
        e.preventDefault();
        if (!evalTargetSchedule || hrEvaluationSubmitted) return;

        const allQuestionsRated = hrEvalQuestions.length === 5
            && hrEvalQuestions.every((question) => hrEvalAnswers[question.id]?.rating);
        setHrRatingValidationVisible(true);
        if (!allQuestionsRated) {
            const firstQuestionMissingRating = hrEvalQuestions.find(
                (question) => !hrEvalAnswers[question.id]?.rating
            );
            if (firstQuestionMissingRating) {
                hrRatingRefs.current[firstQuestionMissingRating.id]?.focus();
            }
            return;
        }

        setHrRemarksValidationVisible(true);
        const allRemarksFilled = hrEvalQuestions.every(
            (question) => hrEvalAnswers[question.id]?.remarks?.trim()
        );
        if (!allRemarksFilled) {
            const firstQuestionMissingRemarks = hrEvalQuestions.find(
                (question) => !hrEvalAnswers[question.id]?.remarks?.trim()
            );
            if (firstQuestionMissingRemarks) {
                hrRemarksRefs.current[firstQuestionMissingRemarks.id]?.focus();
            }
            return;
        }

        setIsSubmittingEval(true);
        try {
            const payload = {
                answers: hrEvalQuestions.map((question) => ({
                    question_id: question.id,
                    rating: Number(hrEvalAnswers[question.id].rating),
                    remarks: hrEvalAnswers[question.id].remarks.trim(),
                })),
            };
            const res = await api.post(
                `/company/hiring-process/interviews/${evalTargetSchedule.id}/hr-evaluation`,
                payload,
                { headers: getCompanyHeaders() }
            );

            if (res.data?.success) {
                sweetAlert.success(
                    `HR Round 1 ${res.data.data.status === "pass" ? "passed" : "failed"}: ${Number(res.data.data.score).toFixed(1)}`
                );
                setEvalModalOpen(false);
                loadSchedules(currentPage);
            }
        } catch (err) {
            sweetAlert.error(
                err.response?.data?.message || "Failed to submit HR Round 1 evaluation."
            );
        } finally {
            setIsSubmittingEval(false);
        }
    };

    // Submit Evaluation
    const handleSubmitEvaluation = async (e) => {
        e.preventDefault();
        if (!evalTargetSchedule) return;
        if (calculateTimeLeft(evalTargetSchedule).isExpired) {
            sweetAlert.warning(`This candidate round is auto-disabled after ${getScheduleDeadlineHours(evalTargetSchedule)} hours. No further actions are allowed.`);
            return;
        }

        setIsSubmittingEval(true);
        try {
            const payload = {
                interview_schedule_id: evalTargetSchedule.id,
                result: evalResult,
                round_status: evalRoundStatus,
                score: evalScore ? Number(evalScore) : null,
                feedback: evalFeedback,
            };

            if (evalTargetSchedule.round_type === "final" && evalResult === "pass") {
                payload.proposed_ctc = proposedCtc ? Number(proposedCtc) : null;
                payload.proposed_joining_date = proposedJoiningDate || null;
            }

            const res = await api.post("/company/hiring-process/interviews-evaluate", payload, {
                headers: getCompanyHeaders(),
            });

            if (res.data?.success) {
                sweetAlert.success(res.data.message || "Evaluation recorded successfully!");
                setEvalModalOpen(false);
                loadSchedules(currentPage);
            }
        } catch (err) {
            const msg = err.response?.data?.message || "Failed to record interview evaluation.";
            sweetAlert.error(msg);
        } finally {
            setIsSubmittingEval(false);
        }
    };

    const handleSubmitManagementEvaluation = async (decision) => {
        if (!evalTargetSchedule || isSubmittingEval) return;
        if (!mgmtRemarks.trim()) {
            sweetAlert.warning("Overall management remarks are required before submitting.");
            return;
        }

        setIsSubmittingEval(true);
        try {
            const payload = {
                decision,
                remarks: mgmtRemarks.trim(),
            };
            const res = await api.post(
                `/company/hiring-process/interviews/${evalTargetSchedule.id}/management-evaluation`,
                payload,
                { headers: getCompanyHeaders() }
            );
            if (res.data?.success) {
                sweetAlert.success(res.data.message || "Management evaluation recorded successfully.");
                setEvalModalOpen(false);
                loadSchedules(currentPage);
            }
        } catch (err) {
            const errors = err.response?.data?.errors;
            const firstError = errors ? Object.values(errors).flat()[0] : null;
            sweetAlert.error(firstError || err.response?.data?.message || "Failed to submit Management evaluation.");
        } finally {
            setIsSubmittingEval(false);
        }
    };

    const handleOpenLoiPermission = async (schedule) => {
        setLoiTargetSchedule(schedule);
        setLoiCandidateData(null);
        setLoiPreviousApprovals([]);
        setLoiProposedCtc(schedule.application?.expected_ctc ? String(schedule.application.expected_ctc) : "");
        setLoiStipendAmount("");
        setLoiStipendPeriod("month");
        setLoiInternshipDuration("");
        setLoiReportingManager("");
        setLoiJoiningDate("");
        setShowLoiDatePicker(false);
        const currentDate = new Date();
        setLoiCalendarMonth(new Date(currentDate.getFullYear(), currentDate.getMonth(), 1));
        setLoiCompensationDetails("");
        setLoiRequestRemarks("");
        setIsLoadingLoiModal(true);
        setLoiModalOpen(true);

        try {
            const res = await api.get(
                `/company/hiring-process/applications/${schedule.application_id}/loi-history`,
                { headers: getCompanyHeaders() }
            );
            const data = res.data?.data || {};
            setLoiCandidateData(data);
            setLoiPreviousApprovals(data.approvals || []);
            if (data.candidate?.expected_ctc) {
                setLoiProposedCtc(String(data.candidate.expected_ctc));
            }
        } catch (err) {
            setLoiModalOpen(false);
            sweetAlert.error(err.response?.data?.message || "Failed to load LOI permission request details.");
        } finally {
            setIsLoadingLoiModal(false);
        }
    };

    const formatLoiDateLabel = (value) => {
        if (!value) return "Select date";
        const date = new Date(`${value}T12:00:00`);
        return date.toLocaleDateString("en-US", {
            month: "short",
            day: "2-digit",
            year: "numeric",
        });
    };

    const getLoiCalendarDays = () => {
        const year = loiCalendarMonth.getFullYear();
        const month = loiCalendarMonth.getMonth();
        const firstDay = new Date(year, month, 1).getDay();
        const daysInMonth = new Date(year, month + 1, 0).getDate();

        return [
            ...Array(firstDay).fill(null),
            ...Array.from({ length: daysInMonth }, (_, index) => index + 1),
        ];
    };

    const selectLoiCalendarDate = (day) => {
        if (!day) return;
        const month = String(loiCalendarMonth.getMonth() + 1).padStart(2, "0");
        setLoiJoiningDate(`${loiCalendarMonth.getFullYear()}-${month}-${String(day).padStart(2, "0")}`);
        setShowLoiDatePicker(false);
    };

    const handleSubmitLoiPermission = async (e) => {
        e.preventDefault();
        if (!loiTargetSchedule || isSubmittingLoi) return;
        if (!isInternLoi && (!loiProposedCtc || Number(loiProposedCtc) <= 0)) {
            sweetAlert.warning("Please enter a valid Proposed Annual CTC.");
            return;
        }
        if (isInternLoi && (
            !loiStipendAmount
            || Number(loiStipendAmount) <= 0
            || !loiStipendPeriod
            || !loiInternshipDuration.trim()
            || !loiReportingManager.trim()
        )) {
            sweetAlert.warning("Enter the approved stipend, stipend period, internship duration, and reporting supervisor.");
            return;
        }
        if (!loiJoiningDate) {
            sweetAlert.warning("Please select a valid Date of Joining.");
            return;
        }

        setIsSubmittingLoi(true);
        try {
            const payload = {
                proposed_ctc: isInternLoi ? null : Number(loiProposedCtc),
                proposed_joining_date: loiJoiningDate,
                compensation_details: loiCompensationDetails.trim() || null,
                request_remarks: loiRequestRemarks.trim() || null,
                stipend_amount: isInternLoi ? Number(loiStipendAmount) : null,
                stipend_period: isInternLoi ? loiStipendPeriod : null,
                internship_duration: isInternLoi ? loiInternshipDuration.trim() : null,
                reporting_manager: isInternLoi ? loiReportingManager.trim() : null,
            };
            const res = await api.post(
                `/company/hiring-process/applications/${loiTargetSchedule.application_id}/loi-permission`,
                payload,
                { headers: getCompanyHeaders() }
            );
            if (res.data?.success) {
                sweetAlert.success(res.data.message || "LOI permission request sent to Company Admin.");
                setLoiModalOpen(false);
                loadSchedules(currentPage);
            }
        } catch (err) {
            const errors = err.response?.data?.errors;
            const firstError = errors ? Object.values(errors).flat()[0] : null;
            sweetAlert.error(firstError || err.response?.data?.message || "Failed to submit LOI permission request.");
        } finally {
            setIsSubmittingLoi(false);
        }
    };

    const handleOpenLoiPreview = async (schedule) => {
        const approvalId = schedule.latest_loi_approval?.id;
        if (!approvalId) return;
        setLoiPreviewContext({ applicationId: schedule.application_id, approvalId, schedule });
        setLoiPreviewData(null);
        setIsLoadingLoiPreview(true);
        setLoiPreviewModalOpen(true);

        try {
            const res = await api.get(
                `/company/hiring-process/applications/${schedule.application_id}/loi-approvals/${approvalId}/preview`,
                { headers: getCompanyHeaders() }
            );
            setLoiPreviewData(res.data?.data || null);
        } catch (err) {
            setLoiPreviewModalOpen(false);
            sweetAlert.error(err.response?.data?.message || "Failed to load Final LOI preview.");
        } finally {
            setIsLoadingLoiPreview(false);
        }
    };

    const handleSendFinalLoi = async () => {
        if (!loiPreviewContext || isSendingLoi) return;
        setIsSendingLoi(true);
        try {
            const res = await api.post(
                `/company/hiring-process/applications/${loiPreviewContext.applicationId}/loi-approvals/${loiPreviewContext.approvalId}/send`,
                {},
                { headers: getCompanyHeaders() }
            );
            if (res.data?.success) {
                sweetAlert.success(res.data.message || "Final LOI offer email queued for delivery!");
                setLoiPreviewModalOpen(false);
                loadSchedules(currentPage);
            }
        } catch (err) {
            const errors = err.response?.data?.errors;
            const firstError = errors ? Object.values(errors).flat()[0] : null;
            sweetAlert.error(firstError || err.response?.data?.message || "Failed to send Final LOI.");
        } finally {
            setIsSendingLoi(false);
        }
    };

    const handleOpenLoiHistory = async (schedule) => {
        setLoiHistoryTarget(schedule);
        setLoiHistoryData(null);
        setIsLoadingLoiHistory(true);
        setLoiHistoryModalOpen(true);
        try {
            const res = await api.get(
                `/company/hiring-process/applications/${schedule.application_id}/loi-history`,
                { headers: getCompanyHeaders() }
            );
            setLoiHistoryData(res.data?.data || null);
        } catch (err) {
            setLoiHistoryModalOpen(false);
            sweetAlert.error(err.response?.data?.message || "Failed to load LOI & document history.");
        } finally {
            setIsLoadingLoiHistory(false);
        }
    };

    const handleVerifyDocument = async (documentId, verificationStatus) => {
        if (!loiHistoryTarget || verifyingDocId) return;
        let remarks = "";
        if (verificationStatus === "rejected") {
            remarks = window.prompt("Enter rejection remarks for this document:") || "";
            if (!remarks.trim()) {
                sweetAlert.warning("Rejection remarks are required.");
                return;
            }
        }
        setVerifyingDocId(documentId);
        try {
            const res = await api.patch(
                `/company/hiring-process/applications/${loiHistoryTarget.application_id}/documents/${documentId}/verification`,
                { status: verificationStatus, remarks: remarks.trim() || null },
                { headers: getCompanyHeaders() }
            );
            if (res.data?.success) {
                sweetAlert.success(res.data.message || "Document verification updated.");
                handleOpenLoiHistory(loiHistoryTarget);
            }
        } catch (err) {
            sweetAlert.error(err.response?.data?.message || "Failed to update document verification.");
        } finally {
            setVerifyingDocId(null);
        }
    };

    const handleDownloadCandidateDoc = async (documentId, filename) => {
        try {
            const res = await api.get(`/company/hiring-process/documents/${documentId}/download`, {
                headers: getCompanyHeaders(),
                responseType: "blob",
            });
            const url = window.URL.createObjectURL(new Blob([res.data]));
            const link = document.createElement("a");
            link.href = url;
            link.setAttribute("download", filename || `document-${documentId}`);
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(url);
        } catch {
            sweetAlert.error("Unable to download document.");
        }
    };

    // Open Reschedule Modal
    const handleOpenReschedule = (schedule) => {
        if (calculateTimeLeft(schedule).isExpired) {
            return;
        }
        if (schedule.can_reschedule === false) {
            sweetAlert.warning("Evaluated interviews and interviews with two reschedules cannot be rescheduled.");
            return;
        }

        setReschedTargetSchedule(schedule);
        const [d, t] = (schedule.scheduled_at || "").split("T");
        setReschedDate(d || "");
        setReschedTime((t || "11:00").substring(0, 5));
        setReschedDuration(schedule.duration_minutes || 45);
        setReschedMeetingType(schedule.meeting_type || "online");
        setReschedMeetingLink(schedule.meeting_link || "");
        setReschedInterviewerName(schedule.interviewer_name || schedule.interviewer?.name || "Panel Member");
        setReschedInterviewerEmail(schedule.interviewer_email || schedule.interviewer?.email || "");
        setReschedReason("");
        setReschedModalOpen(true);
    };

    // Submit Reschedule
    const handleSubmitReschedule = async (e) => {
        e.preventDefault();
        if (!reschedTargetSchedule) return;
        if (calculateTimeLeft(reschedTargetSchedule).isExpired) {
            const deadlineHours = getScheduleDeadlineHours(reschedTargetSchedule);
            sweetAlert.warning(`This candidate round is auto-disabled after ${deadlineHours} hours. Rescheduling is not allowed.`);
            return;
        }
        if (reschedTargetSchedule.can_reschedule === false) {
            sweetAlert.warning("This interview cannot be rescheduled again.");
            return;
        }

        setIsSubmittingResched(true);
        try {
            const scheduledAt = `${reschedDate} ${reschedTime}:00`;
            const isWritten = reschedTargetSchedule.round_type === "written";
            const payload = {
                scheduled_at: scheduledAt,
                duration_minutes: isWritten ? null : Number(reschedDuration),
                meeting_type: isWritten ? null : reschedMeetingType,
                meeting_link: !isWritten && reschedMeetingType === "online" ? reschedMeetingLink : null,
                interviewer_name: isWritten ? null : reschedInterviewerName,
                interviewer_email: isWritten ? null : reschedInterviewerEmail,
                reschedule_reason: reschedReason,
            };

            const res = await api.post(
                `/company/hiring-process/interviews-reschedule/${reschedTargetSchedule.id}`,
                payload,
                { headers: getCompanyHeaders() }
            );

            if (res.data?.success) {
                sweetAlert.success(res.data.message || "Interview rescheduled successfully!");
                setReschedModalOpen(false);
                loadSchedules(currentPage);
            }
        } catch (err) {
            const msg = err.response?.data?.message || "Failed to reschedule interview.";
            sweetAlert.error(msg);
        } finally {
            setIsSubmittingResched(false);
        }
    };

    const isHrRound = evalTargetSchedule?.round_type === "written";
    const isFinalRound = evalTargetSchedule?.round_type === "final";
    const storedUser = (() => {
        try {
            const raw = localStorage.getItem("user") || sessionStorage.getItem("user");
            return raw ? JSON.parse(raw) : null;
        } catch {
            return null;
        }
    })();
    const hrCalculatedScore = hrEvalQuestions.reduce(
        (total, question) => total + (HR_RATING_POINTS[hrEvalAnswers[question.id]?.rating] || 0),
        0
    );
    const hrQuestionsRated = hrEvalQuestions.length === 5
        && hrEvalQuestions.every((question) => hrEvalAnswers[question.id]?.rating);

    const renderRoundCell = (schedule, roundType, label) => {
        if (!schedule) {
            return (
                <td key={roundType} className="candidate-round-cell">
                    <div className={`candidate-round-card ${roundType} candidate-round-empty`}>
                        <span className={`round-pill ${roundType}`}>{label}</span>
                        <span className="candidate-round-empty-message">Not scheduled</span>
                    </div>
                </td>
            );
        }

        const timeInfo = calculateTimeLeft(schedule);
        const isRowDisabled = timeInfo.isExpired;
        const latestResult = schedule.latest_evaluation?.result;
        const scoreValue = schedule.latest_evaluation?.score;
        const numericScore = Number(scoreValue);
        const roundScore = scoreValue !== null
            && scoreValue !== undefined
            && scoreValue !== ""
            && Number.isFinite(numericScore)
            ? numericScore.toFixed(1)
            : null;
        const roundStatus = latestResult === "pass"
            ? "pass"
            : latestResult === "fail"
                ? "reject"
                : latestResult === "on_hold"
                    ? "on_hold"
                    : latestResult === "awaited"
                        ? "awaited"
                        : isRowDisabled
                            ? "expired"
                            : (schedule.round_status || "pending");
        const scheduledTime = new Date(schedule.scheduled_at).getTime();
        const isUpcomingSchedule = !schedule.latest_evaluation
            && !isRowDisabled
            && schedule.status !== "completed"
            && Number.isFinite(scheduledTime)
            && scheduledTime > currentTime;
        const displayRoundStatus = isUpcomingSchedule ? "scheduled" : roundStatus;
        const hasEvaluationOutcome = ["pass", "reject", "fail", "on_hold", "awaited"].includes(displayRoundStatus);
        const technicalFormUnavailable = roundType === "technical"
            && !schedule.technical_evaluation_url;
        const evaluationTimeCheck = canOpenRoundEvaluation(
            schedule,
            roundType,
            getEvaluationRoundLabel(roundType)
        );
        const isTooEarly = !evaluationTimeCheck.allowed;
        const evaluationUnavailable = isRowDisabled || technicalFormUnavailable || isTooEarly;
        const hideEvaluateAction = roundType !== "written" && Boolean(schedule.latest_evaluation);
        const rescheduleCount = Number(schedule.reschedule_count ?? 0);
        const maxReschedules = Number(schedule.max_reschedules ?? 2);
        const canShowReschedule = roundType !== "written"
            && !isRowDisabled
            && schedule.can_reschedule !== false
            && rescheduleCount < maxReschedules;

        return (
            <td key={roundType} className="candidate-round-cell">
                <div className={`candidate-round-card ${roundType}${isRowDisabled ? " expired" : ""}`}>
                    <div className="candidate-round-header">
                        <div className="candidate-round-heading">
                            <span className={`round-pill ${roundType}`}>{label}</span>
                            <span className="candidate-round-date">{formatDate(schedule.scheduled_at)}</span>
                            {roundType !== "final" && (
                                <span className={`candidate-round-score${roundScore ? "" : " pending"}`}>
                                    Score: {roundScore || "Not evaluated"}
                                </span>
                            )}
                        </div>
                        <div className="candidate-round-header-badges">
                            <span className="candidate-round-attempt">Attempt #{schedule.attempt_number}</span>
                            {displayRoundStatus === "pass" ? (
                                <span className="timer-badge cleared">
                                    <Clock size={11} />
                                    <span>Passed</span>
                                </span>
                            ) : (
                                <span className={`round-status-pill round-status-display ${displayRoundStatus}`}>
                                    {displayRoundStatus === "scheduled"
                                        ? "Scheduled"
                                        : (displayRoundStatus === "reject" || displayRoundStatus === "fail")
                                            ? "✗ Reject"
                                            : displayRoundStatus === "on_hold"
                                                ? "◷ On Hold"
                                                : displayRoundStatus === "awaited"
                                                    ? "◷ Awaited"
                                                : displayRoundStatus === "expired"
                                                    ? "⚠ Expired"
                                                    : "⏳ Pending"}
                                </span>
                            )}
                            {!hasEvaluationOutcome && timeInfo.type !== "cleared" && !timeInfo.isExpired && (
                                <span
                                    className={`timer-badge ${timeInfo.type}`}
                                    title={`${getScheduleDeadlineHours(schedule)}-hour SLA deadline: ${formatDate(getScheduleExpiresAt(schedule))}`}
                                >
                                    <Clock size={11} />
                                    <span>{timeInfo.text}</span>
                                </span>
                            )}
                        </div>
                    </div>
                    <div className="candidate-round-actions">
                        <button
                            type="button"
                            className="action-btn view-details"
                            title="View full interview details"
                            onClick={() => handleOpenDetails(schedule)}
                        >
                            <Eye size={13} />
                            <span>Details</span>
                        </button>
                        {!hideEvaluateAction && (
                            isRowDisabled ? (
                                <button
                                    type="button"
                                    className="action-btn evaluate disabled"
                                    title={`This candidate round is auto-disabled after ${getScheduleDeadlineHours(schedule)} hours.`}
                                    disabled
                                >
                                    <Clock size={13} />
                                    <span>Disabled</span>
                                </button>
                            ) : technicalFormUnavailable ? (
                                <button
                                    type="button"
                                    className="action-btn evaluate disabled"
                                    title="The Technical evaluation has already been submitted or its link is no longer available."
                                    disabled
                                >
                                    <CheckCircle2 size={13} />
                                    <span>Evaluate</span>
                                </button>
                            ) : isTooEarly ? (
                                <button
                                    type="button"
                                    className="action-btn evaluate disabled"
                                    title={evaluationTimeCheck.message}
                                    onClick={() => sweetAlert.warning(evaluationTimeCheck.message)}
                                >
                                    <Clock size={13} />
                                    <span>Evaluate</span>
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    className="action-btn evaluate"
                                    title="Open this round's evaluation"
                                    onClick={() => handleOpenEvaluate(schedule)}
                                >
                                    <CheckCircle2 size={13} />
                                    <span>Evaluate</span>
                                </button>
                            )
                        )}
                        {roundType === "final"
                            && schedule.management_loi_eligible
                            && (schedule.can_initiate_loi || schedule.can_send_loi || schedule.latest_loi_approval) && (
                            <>
                                {schedule.can_initiate_loi && (
                                    <button
                                        type="button"
                                        className="action-btn view-details"
                                        title="Open LOI permission action"
                                        onClick={() => handleOpenLoiPermission(schedule)}
                                    >
                                        <FileText size={13} />
                                        <span>{schedule.latest_loi_approval?.status === "rejected" ? "Revise LOI" : "LOI"}</span>
                                    </button>
                                )}
                                {schedule.can_send_loi && (
                                    <button
                                        type="button"
                                        className="action-btn evaluate"
                                        title="Preview and send the LOI"
                                        onClick={() => handleOpenLoiPreview(schedule)}
                                    >
                                        <Send size={13} />
                                        <span>Send LOI</span>
                                    </button>
                                )}
                                {schedule.latest_loi_approval && (
                                    <button
                                        type="button"
                                        className="action-btn view"
                                        title="View LOI history and documents"
                                        onClick={() => handleOpenLoiHistory(schedule)}
                                    >
                                        <History size={13} />
                                        <span>LOI &amp; Docs</span>
                                    </button>
                                )}
                            </>
                        )}
                        {canShowReschedule && (
                            <button
                                type="button"
                                className="action-btn reschedule"
                                title={`${roundType.charAt(0).toUpperCase() + roundType.slice(1)} reschedules: ${rescheduleCount} of ${maxReschedules}`}
                                onClick={() => handleOpenReschedule(schedule)}
                            >
                                <CalendarSync size={13} />
                                <span>Reschedule</span>
                            </button>
                        )}
                    </div>
                </div>
            </td>
        );
    };

    const interviewStatCards = [
        {
            key: "all",
            label: "Total Interviews",
            value: stats.total,
            icon: Calendar,
            tone: "all",
            filter: "all",
            isActive: roundFilter === "all" && !pendingApprovalOnly && statusFilter === "all" && roundStatusFilter === "all",
        },
        {
            key: "written",
            label: "Round 1 (Written)",
            value: stats.written_rounds,
            icon: FileText,
            tone: "written",
            filter: "written",
            isActive: roundFilter === "written" && !pendingApprovalOnly && statusFilter === "all" && roundStatusFilter === "all",
        },
        {
            key: "technical",
            label: "Round 2 (Technical)",
            value: stats.technical_rounds,
            icon: Clock,
            tone: "technical",
            filter: "technical",
            isActive: roundFilter === "technical" && !pendingApprovalOnly && statusFilter === "all" && roundStatusFilter === "all",
        },
        {
            key: "final",
            label: "Round 3 (Final)",
            value: stats.final_rounds,
            icon: UserCheck,
            tone: "final",
            filter: "final",
            isActive: roundFilter === "final" && !pendingApprovalOnly && statusFilter === "all" && roundStatusFilter === "all",
        },
        {
            key: "pending-approvals",
            label: "Admin Approval Pending",
            value: stats.pending_approvals,
            icon: ShieldAlert,
            tone: "approvals",
            filter: "pending_approval",
            isActive: pendingApprovalOnly,
        },
    ];

    return (
        <div className="interviews-page">
            {/* Header & Breadcrumb */}
            <div className="interviews-page-header">
                <div className="interviews-breadcrumb">
                    <button
                        type="button"
                        className="interviews-breadcrumb-home"
                        onClick={() => navigateTo("/company/dashboard")}
                    >
                        Dashboard
                    </button>
                    <span>/</span>
                    <span className="interviews-breadcrumb-parent">Hiring Process</span>
                    <span>/</span>
                    <span className="interviews-breadcrumb-current">Interviews &amp; Rounds</span>
                </div>

                <div className="interviews-header-row">
                    <div className="interviews-title-section">
                        <div className="interviews-title-icon">
                            <CalendarCheck size={26} strokeWidth={2.2} />
                        </div>
                        <div>
                            <h1>Interview Schedules &amp; Rounds</h1>
                            <p>
                                Manage round-wise schedules (HR, Technical, Final), candidate evaluations, and automated hiring workflows.
                            </p>
                        </div>
                    </div>

                    <div className="interviews-header-actions">
                        <button
                            type="button"
                            className="interviews-add-button"
                            onClick={() => navigateTo("/company/hiring-process/interviews/schedule")}
                        >
                            <CalendarPlus size={18} strokeWidth={2.2} />
                            <span>Schedule New Interview</span>
                        </button>
                    </div>
                </div>
            </div>

            {/* Metric Summary Cards */}
            <div className="interviews-stats-grid">
                {interviewStatCards.map((card) => {
                    const StatIcon = card.icon;

                    return (
                        <button
                            key={card.key}
                            type="button"
                            className={`interviews-stat-card ${card.isActive ? "is-active" : ""}`}
                            aria-pressed={card.isActive}
                            title={`Show ${card.label.toLowerCase()}`}
                            onClick={() => handleStatsCardFilter(card.filter)}
                        >
                            <span className="stat-card-left">
                                <span className={`stat-card-icon ${card.tone}`}>
                                    <StatIcon size={20} />
                                </span>
                                <span className="stat-card-info">
                                    <span className="stat-card-value">{card.value}</span>
                                    <span className="stat-card-label">{card.label}</span>
                                </span>
                            </span>
                        </button>
                    );
                })}
            </div>

            {/* Main Table Card */}
            <div className="interviews-main-card">
                {/* Filter Bar */}
                <div className="interviews-filter-bar">
                    <div className="interviews-search-box">
                        <Search size={16} />
                        <input
                            type="text"
                            className="interviews-search-input"
                            placeholder="Search by code, candidate name, email, phone..."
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

                    <div className="interviews-filters-group">
                        <select
                            className="filter-select"
                            value={roundFilter}
                            onChange={(e) => {
                                setRoundFilter(e.target.value);
                                setPendingApprovalOnly(false);
                                setCurrentPage(1);
                            }}
                        >
                            <option value="all">All Rounds</option>
                            <option value="written">Round 1 — Written</option>
                            <option value="technical">Round 2 — Technical</option>
                            <option value="final">Round 3 — Final</option>
                        </select>

                        <select
                            className="filter-select"
                            value={roundStatusFilter}
                            onChange={(e) => {
                                setRoundStatusFilter(e.target.value);
                                setCurrentPage(1);
                            }}
                            title="Filter by Round Evaluation Status"
                        >
                            <option value="all">All Round Statuses</option>
                            <option value="pending">⏳ Pending Evaluation</option>
                            <option value="pass">✓ Passed / Cleared</option>
                            <option value="reject">✗ Rejected</option>
                            <option value="awaited">◷ Awaited</option>
                            <option value="expired">⚠ Auto-Disabled</option>
                        </select>

                        <select
                            className="filter-select"
                            value={statusFilter}
                            onChange={(e) => {
                                setStatusFilter(e.target.value);
                                setCurrentPage(1);
                            }}
                        >
                            <option value="all">All Schedule Statuses</option>
                            <option value="scheduled">Scheduled</option>
                            <option value="completed">Completed</option>
                            <option value="rescheduled">Rescheduled</option>
                            <option value="expired">Expired / Auto-Disabled</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="no_show">No Show</option>
                        </select>
                    </div>
                </div>

                {/* Responsive Table */}
                <div className="interviews-table-responsive">
                    <table className="interviews-table interviews-candidate-table">
                        <thead>
                            <tr>
                                <th>Candidate</th>
                                <th>Round 1 — HR</th>
                                <th>Round 2 — Technical</th>
                                <th>Round 3 — Final</th>
                            </tr>
                        </thead>
                        <tbody>
                            {isLoading ? (
                                <tr>
                                    <td colSpan={4} style={{ textAlign: "center", padding: "48px 0" }}>
                                        <div style={{ display: "inline-flex", alignItems: "center", gap: 10, color: "#64748b" }}>
                                            <Loader2 size={20} className="animate-spin" />
                                            <span>Loading interview schedules...</span>
                                        </div>
                                    </td>
                                </tr>
                            ) : schedules.length === 0 ? (
                                <tr>
                                    <td colSpan={4} style={{ textAlign: "center", padding: "48px 20px" }}>
                                        <div style={{ display: "flex", flexDirection: "column", alignItems: "center", gap: 8 }}>
                                            <CalendarCheck size={36} color="#94a3b8" />
                                            <span style={{ fontSize: 15, fontWeight: 600, color: "#0f172a" }}>No interview schedules found</span>
                                            <p style={{ fontSize: 13, color: "#64748b", margin: 0 }}>
                                                Select a candidate from the Applications module to schedule their first round.
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                            ) : (
                                schedules.map((candidate) => {
                                    const progressSummary = getCandidateProgressSummary(candidate);
                                    const loiStatus = getCandidateLoiStatus(candidate.rounds?.final);
                                    const experienceYears = candidate.application?.total_experience_years;
                                    const isDossierDisabled = hasUnevaluatedScheduledRound(candidate);

                                    return (
                                        <tr key={candidate.application_id} className="candidate-group-row">
                                            <td className="candidate-group-cell">
                                                <div className="candidate-cell">
                                                    <span className="app-code-pill">
                                                        <Tag size={10} />
                                                        <span className="app-code-text">
                                                            {candidate.application?.application_code || "Application"}
                                                        </span>
                                                    </span>
                                                    <div className="candidate-name-row">
                                                        <span
                                                            className="candidate-name-link"
                                                            onClick={() => handleOpenDetails(candidate.latest_schedule)}
                                                            title="Click to view the latest interview details"
                                                        >
                                                            {candidate.application?.full_name || "Candidate"}
                                                        </span>
                                                        {loiStatus && (
                                                            <span
                                                                className={`candidate-loi-status-badge ${loiStatus.state}`}
                                                                title={loiStatus.description || loiStatus.label}
                                                                aria-label={loiStatus.description || loiStatus.label}
                                                                role="img"
                                                            >
                                                                <span>{loiStatus.label}</span>
                                                                <span className="candidate-loi-status-icon" aria-hidden="true">
                                                                    {loiStatus.icon}
                                                                </span>
                                                            </span>
                                                        )}
                                                    </div>
                                                    <span className="candidate-subtext">
                                                        Experience: {experienceYears === null || experienceYears === undefined
                                                            ? "Not provided"
                                                            : `${experienceYears} years`}
                                                    </span>
                                                    <div className="candidate-summary-badges">
                                                        <div className={`candidate-progress-summary ${progressSummary.type}`}>
                                                            <span>{progressSummary.round}</span>
                                                            <strong>{progressSummary.value}</strong>
                                                        </div>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        className="action-btn view candidate-dossier-button"
                                                        disabled={isDossierDisabled}
                                                        title={isDossierDisabled
                                                            ? "Evaluate all scheduled rounds before opening the Candidate Dossier"
                                                            : "View Candidate Dossier & Progression"}
                                                        onClick={() => navigateTo(
                                                            `/company/hiring-process/interviews/schedule?application_id=${candidate.application_id}`
                                                        )}
                                                    >
                                                        <UserCheck size={13} />
                                                        <span>Dossier</span>
                                                    </button>
                                                </div>
                                            </td>
                                            {renderRoundCell(candidate.rounds?.written, "written", "Round 1 — HR")}
                                            {renderRoundCell(candidate.rounds?.technical, "technical", "Round 2 — Technical")}
                                            {renderRoundCell(candidate.rounds?.final, "final", "Round 3 — Final")}
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Pagination */}
                {!isLoading && pagination.total > 0 && pagination.last_page > 1 && (
                    <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", padding: "14px 20px", borderTop: "1px solid #e2e8f0", fontSize: 12.5, color: "#64748b" }}>
                        <span>
                            Showing Page <strong>{pagination.current_page}</strong> of <strong>{pagination.last_page}</strong> ({pagination.total} candidates)
                        </span>
                        <div style={{ display: "flex", gap: 8 }}>
                            <button
                                type="button"
                                className="action-btn view"
                                disabled={pagination.current_page <= 1}
                                onClick={() => setCurrentPage((p) => Math.max(1, p - 1))}
                            >
                                <ChevronLeft size={14} />
                                <span>Prev</span>
                            </button>
                            <button
                                type="button"
                                className="action-btn view"
                                disabled={pagination.current_page >= pagination.last_page}
                                onClick={() => setCurrentPage((p) => Math.min(pagination.last_page, p + 1))}
                            >
                                <span>Next</span>
                                <ChevronRight size={14} />
                            </button>
                        </div>
                    </div>
                )}
            </div>

            {/* EVALUATION MODAL */}
            {evalModalOpen && evalTargetSchedule && (
                <div className="modal-overlay">
                    <div className={`modal-card ${isFinalRound ? "management-evaluation-modal" : ""}`}>
                        <div className="modal-header">
                            <h3 className="modal-title">
                                {isHrRound
                                    ? "HR Round 1 Evaluation"
                                    : isFinalRound
                                        ? "Management Round 3 Evaluation"
                                    : `Record Evaluation — ${evalTargetSchedule.round_type?.toUpperCase()} ROUND`}
                            </h3>
                            <button
                                type="button"
                                className="modal-close-btn"
                                onClick={() => setEvalModalOpen(false)}
                            >
                                <X size={18} />
                            </button>
                        </div>
                        <form onSubmit={isHrRound ? handleSubmitHrEvaluation : handleSubmitEvaluation}>
                            <div className="modal-body">
                                <div style={{ background: "#f8fafc", padding: "12px 16px", borderRadius: 8, fontSize: 12.5, color: "#475569" }}>
                                    Candidate: <strong>{evalTargetSchedule.application?.full_name}</strong> (<code>{evalTargetSchedule.interview_code}</code>)
                                </div>

                                {isHrRound ? (
                                    <>
                                        {isLoadingHrEvaluation ? (
                                            <div className="hr-evaluation-loading">
                                                <Loader2 size={18} className="animate-spin" />
                                                <span>Loading active HR questions...</span>
                                            </div>
                                        ) : (
                                            <>
                                                {hrEvalQuestions.map((question, index) => {
                                                    const selectedRating = Number(hrEvalAnswers[question.id]?.rating || 0);
                                                    const ratingMissing = hrRatingValidationVisible && !selectedRating;
                                                    const remarksMissing = hrRemarksValidationVisible
                                                        && !hrEvalAnswers[question.id]?.remarks?.trim();

                                                    return (
                                                        <section className="hr-evaluation-question" key={question.id}>
                                                            <div className="hr-evaluation-question-title">
                                                                <span>Question {index + 1}</span>
                                                                <div className="hr-evaluation-question-line">
                                                                    <strong>{question.question_text}</strong>
                                                                    <div className="hr-rating-control">
                                                                        <div
                                                                            className={`hr-rating-options ${ratingMissing ? "hr-rating-invalid" : ""}`}
                                                                            role="group"
                                                                            aria-label={`Required rating for question ${index + 1}`}
                                                                            aria-invalid={ratingMissing}
                                                                        >
                                                                            {[1, 2, 3].map((rating) => (
                                                                                <button
                                                                                    type="button"
                                                                                    key={rating}
                                                                                    className={`hr-rating-option ${selectedRating >= rating ? "selected" : ""}`}
                                                                                    aria-label={`Rate ${rating} ${rating === 1 ? "star" : "stars"}`}
                                                                                    aria-pressed={selectedRating === rating}
                                                                                    disabled={hrEvaluationSubmitted}
                                                                                    ref={rating === 1 ? (element) => {
                                                                                        hrRatingRefs.current[question.id] = element;
                                                                                    } : undefined}
                                                                                    onClick={() => setHrEvalAnswers((current) => ({
                                                                                        ...current,
                                                                                        [question.id]: {
                                                                                            ...current[question.id],
                                                                                            rating: selectedRating === rating ? null : rating,
                                                                                        },
                                                                                    }))}
                                                                                >
                                                                                    <span aria-hidden="true">{selectedRating >= rating ? "★" : "☆"}</span>
                                                                                </button>
                                                                            ))}
                                                                        </div>
                                                                        {selectedRating > 0 && (
                                                                            <span className={`hr-rating-description rating-${selectedRating}`} aria-live="polite">
                                                                                {HR_RATING_LABELS[selectedRating]}
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div className="form-field">
                                                                <label className="form-label" htmlFor={`hr-remarks-${question.id}`}>
                                                                    Remarks / Observations <span className="hr-required-mark">*</span>
                                                                </label>
                                                                <textarea
                                                                    id={`hr-remarks-${question.id}`}
                                                                    rows={2}
                                                                    maxLength={5000}
                                                                    className={`form-textarea ${remarksMissing ? "hr-field-invalid" : ""}`}
                                                                    aria-required="true"
                                                                    aria-invalid={remarksMissing}
                                                                    ref={(element) => {
                                                                        hrRemarksRefs.current[question.id] = element;
                                                                    }}
                                                                    value={hrEvalAnswers[question.id]?.remarks || ""}
                                                                    disabled={hrEvaluationSubmitted}
                                                                    onChange={(event) => {
                                                                        const remarks = event.target.value;
                                                                        setHrEvalAnswers((current) => ({
                                                                            ...current,
                                                                            [question.id]: {
                                                                                ...current[question.id],
                                                                                remarks,
                                                                            },
                                                                        }));
                                                                    }}
                                                                />
                                                                {remarksMissing && (
                                                                    <span className="hr-field-error" role="alert">
                                                                        Please fill in this field.
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </section>
                                                    );
                                                })}

                                                {hrQuestionsRated && (
                                                    <div className={`hr-score-summary ${hrCalculatedScore >= 7 ? "pass" : "fail"}`}>
                                                        <div>
                                                            <span>Total HR Score</span>
                                                            <strong>{hrCalculatedScore.toFixed(1)}</strong>
                                                        </div>
                                                    </div>
                                                )}

                                                {hrEvaluationSubmitted && (
                                                    <div className="hr-submitted-notice">
                                                        This HR evaluation has already been submitted and cannot be changed.
                                                    </div>
                                                )}
                                            </>
                                        )}
                                    </>
                                ) : isFinalRound ? (
                                    <>
                                        {isLoadingMgmtEvaluation ? (
                                            <div className="hr-eval-loading">
                                                <Loader2 size={20} className="animate-spin" />
                                                <span>Loading candidate dossier, HR &amp; Technical evaluations...</span>
                                            </div>
                                        ) : mgmtEvalData ? (
                                            <div className="mgmt-eval-sections">
                                                {mgmtEvalData.eligibility_message && (
                                                    <div className="hr-submitted-notice" style={{ background: "#fef2f2", borderColor: "#fecaca", color: "#b91c1c" }}>
                                                        <AlertTriangle size={16} />
                                                        <span>{mgmtEvalData.eligibility_message}</span>
                                                    </div>
                                                )}

                                                {/* Candidate Details */}
                                                <section className="mgmt-section-card">
                                                    <h4 className="mgmt-section-title">Candidate Details</h4>
                                                    <div className="mgmt-info-grid">
                                                        <div><span>Candidate Name</span><strong>{mgmtEvalData.candidate?.name || "—"}</strong></div>
                                                        <div><span>Candidate Email</span><strong>{mgmtEvalData.candidate?.email || "—"}</strong></div>
                                                        <div><span>Contact Number</span><strong>{mgmtEvalData.candidate?.phone || "—"}</strong></div>
                                                        <div><span>Designation</span><strong>{mgmtEvalData.candidate?.designation || "—"}</strong></div>
                                                        <div><span>Department</span><strong>{mgmtEvalData.candidate?.department || "—"}</strong></div>
                                                        <div><span>Branch</span><strong>{mgmtEvalData.candidate?.branch || "—"}</strong></div>
                                                        <div><span>Experience</span><strong>{mgmtEvalData.candidate?.experience_years ?? "—"} yrs</strong></div>
                                                        <div><span>Expected CTC</span><strong>{mgmtEvalData.candidate?.expected_ctc ? `₹${mgmtEvalData.candidate.expected_ctc}` : "—"}</strong></div>
                                                        <div>
                                                            <span>Resume</span>
                                                            {mgmtEvalData.candidate?.resume_url ? (
                                                                <a href={mgmtEvalData.candidate.resume_url} target="_blank" rel="noreferrer" className="mgmt-link">
                                                                    View / Download Resume
                                                                </a>
                                                            ) : (
                                                                <strong>Not uploaded</strong>
                                                            )}
                                                        </div>
                                                    </div>
                                                </section>

                                                {/* HR Round 1 Readonly Summary */}
                                                <section className="mgmt-section-card">
                                                    <div className="mgmt-section-header">
                                                        <h4 className="mgmt-section-title">HR Round 1 Evaluation (Readonly)</h4>
                                                        <span className={`result-pill ${mgmtEvalData.hr_evaluation?.result || "pending"}`}>
                                                            {(mgmtEvalData.hr_evaluation?.result || "Pending").toUpperCase()}
                                                        </span>
                                                    </div>
                                                    <div className="mgmt-info-grid">
                                                        <div><span>HR Evaluator</span><strong>{mgmtEvalData.hr_evaluation?.evaluator_name || "—"}</strong></div>
                                                        <div><span>HR Score</span><strong>{mgmtEvalData.hr_evaluation?.score !== null && mgmtEvalData.hr_evaluation?.score !== undefined ? `${Number(mgmtEvalData.hr_evaluation.score).toFixed(1)}` : "—"}</strong></div>
                                                        <div><span>Evaluated At</span><strong>{mgmtEvalData.hr_evaluation?.submitted_at ? formatDate(mgmtEvalData.hr_evaluation.submitted_at) : "—"}</strong></div>
                                                    </div>
                                                    {Array.isArray(mgmtEvalData.hr_evaluation?.answers) && mgmtEvalData.hr_evaluation.answers.length > 0 && (
                                                        <div className="mgmt-answers-list">
                                                            {mgmtEvalData.hr_evaluation.answers.map((ans, idx) => (
                                                                <div key={`hr-ans-${idx}`} className="mgmt-answer-item">
                                                                    <div className="mgmt-answer-head">
                                                                        <strong>Q{idx + 1}. {ans.question_text}</strong>
                                                                        <span className="mgmt-stars">
                                                                            {"★".repeat(Number(ans.rating || 0))}{"☆".repeat(Math.max(0, 3 - Number(ans.rating || 0)))}
                                                                        </span>
                                                                    </div>
                                                                    <p>{ans.remarks || "No remarks"}</p>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    )}
                                                </section>

                                                {/* Technical Round 2 Readonly Summary */}
                                                <section className="mgmt-section-card">
                                                    <div className="mgmt-section-header">
                                                        <h4 className="mgmt-section-title">Technical Round 2 Evaluation (Readonly)</h4>
                                                        <span className={`result-pill ${mgmtEvalData.technical_evaluation?.result || "pending"}`}>
                                                            {(mgmtEvalData.technical_evaluation?.result || "Pending").toUpperCase()}
                                                        </span>
                                                    </div>
                                                    <div className="mgmt-info-grid">
                                                        <div><span>Technical Evaluator</span><strong>{mgmtEvalData.technical_evaluation?.evaluator_name || "—"}</strong></div>
                                                        <div><span>Technical Score</span><strong>{mgmtEvalData.technical_evaluation?.score !== null && mgmtEvalData.technical_evaluation?.score !== undefined ? `${Number(mgmtEvalData.technical_evaluation.score).toFixed(1)}` : "—"}</strong></div>
                                                        <div><span>Evaluated At</span><strong>{mgmtEvalData.technical_evaluation?.submitted_at ? formatDate(mgmtEvalData.technical_evaluation.submitted_at) : "—"}</strong></div>
                                                    </div>
                                                    {Array.isArray(mgmtEvalData.technical_evaluation?.answers) && mgmtEvalData.technical_evaluation.answers.length > 0 && (
                                                        <div className="mgmt-answers-list">
                                                            {mgmtEvalData.technical_evaluation.answers.map((ans, idx) => (
                                                                <div key={`tech-ans-${idx}`} className="mgmt-answer-item">
                                                                    <div className="mgmt-answer-head">
                                                                        <strong>Q{idx + 1}. {ans.question_text}</strong>
                                                                        <span className="mgmt-stars">
                                                                            {"★".repeat(Number(ans.rating || 0))}{"☆".repeat(Math.max(0, 3 - Number(ans.rating || 0)))}
                                                                        </span>
                                                                    </div>
                                                                    <p>{ans.remarks || "No remarks"}</p>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    )}
                                                </section>

                                                {/* Management Evaluation Form */}
                                                <section className="mgmt-section-card">
                                                    <div className="mgmt-section-header">
                                                        <h4 className="mgmt-section-title">Management Evaluation (No Numeric Score Required)</h4>
                                                        {mgmtEvalData.management_evaluation?.submitted_at && (
                                                            <span className={`result-pill ${mgmtEvalData.management_evaluation.decision || "pending"}`}>
                                                                {(mgmtEvalData.management_evaluation.decision || "Submitted").toUpperCase()}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div className="mgmt-info-grid" style={{ marginBottom: 12 }}>
                                                        <div><span>Management Interviewer</span><strong>{mgmtEvalData.management_evaluation?.evaluator_name || storedUser?.name || evalTargetSchedule.interviewer_name || "Management"}</strong></div>
                                                        <div><span>Interview Date</span><strong>{formatDate(evalTargetSchedule.scheduled_at)}</strong></div>
                                                        {mgmtEvalData.management_evaluation?.submitted_at && (
                                                            <div><span>Submitted At</span><strong>{formatDate(mgmtEvalData.management_evaluation.submitted_at)}</strong></div>
                                                        )}
                                                    </div>

                                                    <div className="form-field">
                                                        <label className="form-label">Overall Management Remarks <span className="hr-required-mark">*</span></label>
                                                        <textarea
                                                            rows={3}
                                                            className="form-textarea"
                                                            placeholder="Enter overall management assessment and decision rationale..."
                                                            value={mgmtRemarks}
                                                            disabled={!mgmtEvalData.can_submit}
                                                            onChange={(e) => setMgmtRemarks(e.target.value)}
                                                            required
                                                        />
                                                    </div>

                                                </section>
                                            </div>
                                        ) : null}
                                    </>
                                ) : (
                                    <>
                                        <div className="form-field">
                                            <label className="form-label">Evaluation Result *</label>
                                            <select
                                                className="form-select"
                                                value={evalResult}
                                                onChange={(e) => {
                                                    const result = e.target.value;
                                                    setEvalResult(result);
                                                    setEvalRoundStatus(
                                                        result === "pass"
                                                            ? "pass"
                                                            : result === "fail"
                                                                ? "reject"
                                                                : "pending"
                                                    );
                                                }}
                                                required
                                            >
                                                <option value="pass">PASS / CLEARED (Next Step Unlocked)</option>
                                                <option value="fail">FAIL / REJECT (Application Terminated)</option>
                                                <option value="on_hold">ON HOLD (Pending Review)</option>
                                            </select>
                                        </div>

                                        <div className="form-field">
                                            <label className="form-label">Round Status *</label>
                                            <select
                                                className="form-select"
                                                value={evalRoundStatus}
                                                onChange={(e) => {
                                                    const roundStatus = e.target.value;
                                                    setEvalRoundStatus(roundStatus);
                                                    setEvalResult(
                                                        roundStatus === "pass"
                                                            ? "pass"
                                                            : roundStatus === "reject"
                                                                ? "fail"
                                                                : "on_hold"
                                                    );
                                                }}
                                                required
                                            >
                                                <option value="pending">PENDING</option>
                                                <option value="pass">PASS</option>
                                                <option value="reject">REJECT</option>
                                            </select>
                                        </div>

                                        <div className="form-field">
                                            <label className="form-label">Score (Out of 100)</label>
                                            <input
                                                type="number"
                                                min="0"
                                                max="100"
                                                step="0.5"
                                                className="form-input"
                                                placeholder="e.g., 85"
                                                value={evalScore}
                                                onChange={(e) => setEvalScore(e.target.value)}
                                            />
                                        </div>

                                        <div className="form-field">
                                            <label className="form-label">Interviewer Feedback &amp; Remarks</label>
                                            <textarea
                                                rows={3}
                                                className="form-textarea"
                                                placeholder="Detailed strengths, weaknesses, and recommendation..."
                                                value={evalFeedback}
                                                onChange={(e) => setEvalFeedback(e.target.value)}
                                            />
                                        </div>

                                        {/* Extra fields if Round 3 and Passed */}
                                        {evalTargetSchedule.round_type === "final" && evalResult === "pass" && (
                                            <div style={{ background: "#eef2ff", border: "1px dashed #818cf8", borderRadius: 8, padding: 14 }}>
                                                <div style={{ fontSize: 12, fontWeight: 700, color: "#4338ca", marginBottom: 8 }}>
                                                    ⚡ Final Round Clearance triggers Company Admin Approval Email!
                                                </div>
                                                <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 }}>
                                                    <div className="form-field">
                                                        <label className="form-label">Proposed Annual CTC (INR)</label>
                                                        <input
                                                            type="number"
                                                            className="form-input"
                                                            placeholder="e.g. 450000"
                                                            value={proposedCtc}
                                                            onChange={(e) => setProposedCtc(e.target.value)}
                                                        />
                                                    </div>
                                                    <div className="form-field">
                                                        <label className="form-label">Proposed Joining Date</label>
                                                        <input
                                                            type="date"
                                                            className="form-input"
                                                            value={proposedJoiningDate}
                                                            onChange={(e) => setProposedJoiningDate(e.target.value)}
                                                        />
                                                    </div>
                                                </div>
                                            </div>
                                        )}
                                    </>
                                )}
                            </div>

                            <div className="modal-footer">
                                <button
                                    type="button"
                                    className="btn-secondary"
                                    onClick={() => setEvalModalOpen(false)}
                                >
                                    {isFinalRound && !mgmtEvalData?.can_submit ? "Close" : "Cancel"}
                                </button>
                                {isFinalRound ? (
                                    mgmtEvalData?.can_submit && (
                                        <div className="mgmt-decision-buttons">
                                            <button
                                                type="button"
                                                className="btn-decision reject"
                                                disabled={isSubmittingEval}
                                                onClick={() => handleSubmitManagementEvaluation("reject")}
                                            >
                                                <XCircle size={14} />
                                                <span>Reject</span>
                                            </button>
                                            <button
                                                type="button"
                                                className="btn-decision hold"
                                                disabled={isSubmittingEval}
                                                onClick={() => handleSubmitManagementEvaluation("on_hold")}
                                            >
                                                <PauseCircle size={14} />
                                                <span>On Hold</span>
                                            </button>
                                            <button
                                                type="button"
                                                className="btn-decision awaited"
                                                disabled={isSubmittingEval}
                                                onClick={() => handleSubmitManagementEvaluation("awaited")}
                                            >
                                                <Clock size={14} />
                                                <span>Awaited</span>
                                            </button>
                                            <button
                                                type="button"
                                                className="btn-decision pass"
                                                disabled={isSubmittingEval}
                                                onClick={() => handleSubmitManagementEvaluation("pass")}
                                            >
                                                {isSubmittingEval ? <Loader2 size={14} className="animate-spin" /> : <CheckCircle2 size={14} />}
                                                <span>Pass</span>
                                            </button>
                                        </div>
                                    )
                                ) : (
                                    <button
                                        type="submit"
                                        className="btn-primary"
                                        disabled={
                                            isSubmittingEval
                                            || Boolean(evalTargetSchedule && calculateTimeLeft(evalTargetSchedule).isExpired)
                                            || (isHrRound && (isLoadingHrEvaluation || hrEvaluationSubmitted))
                                        }
                                    >
                                        {isSubmittingEval && <Loader2 size={14} className="animate-spin" />}
                                        <span>{isHrRound ? (hrEvaluationSubmitted ? "Already Submitted" : "Submit HR Evaluation") : "Save &amp; Dispatch Mail"}</span>
                                    </button>
                                )}
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* RESCHEDULE MODAL */}
            {reschedModalOpen && reschedTargetSchedule && (
                <div className="modal-overlay">
                    <div className="modal-card reschedule-modal-card">
                        <div className="modal-header">
                            <h3 className="modal-title">
                                Reschedule Interview Slot — {reschedTargetSchedule.interview_code}
                            </h3>
                            <button
                                type="button"
                                className="modal-close-btn"
                                onClick={() => setReschedModalOpen(false)}
                            >
                                <X size={18} />
                            </button>
                        </div>
                        <form onSubmit={handleSubmitReschedule}>
                            <div className="modal-body">
                                <InterviewDateTimePicker
                                    dateValue={reschedDate}
                                    timeValue={reschedTime}
                                    onDateChange={setReschedDate}
                                    onTimeChange={setReschedTime}
                                    dateLabel="New Date *"
                                    timeLabel="New Time *"
                                />

                                {reschedTargetSchedule.round_type === "written" ? (
                                    <div style={{ background: "#f0fdf4", border: "1px solid #bbf7d0", color: "#166534", padding: "10px 14px", borderRadius: 8, fontSize: 13, marginBottom: 14 }}>
                                        <strong>Round 1: HR Evaluation</strong> - Complete the five-question HR evaluation form to record the result.
                                    </div>
                                ) : (
                                    <>
                                        <div className="form-field">
                                            <label className="form-label">Duration (Minutes) *</label>
                                            <input
                                                type="number"
                                                min="15"
                                                max="480"
                                                className="form-input"
                                                value={reschedDuration}
                                                onChange={(e) => setReschedDuration(e.target.value)}
                                                required
                                            />
                                        </div>

                                        <div className="form-field">
                                            <label className="form-label">Meeting Type *</label>
                                            <select
                                                className="form-select"
                                                value={reschedMeetingType}
                                                onChange={(e) => setReschedMeetingType(e.target.value)}
                                                required
                                            >
                                                <option value="online">Online (Video Meet / Zoom)</option>
                                                <option value="in_person">In-Person (Office Branch)</option>
                                                <option value="telephonic">Telephonic Call</option>
                                            </select>
                                        </div>

                                        {reschedMeetingType === "online" && (
                                            <div className="form-field">
                                                <label className="form-label">Meeting Link</label>
                                                <input
                                                    type="url"
                                                    className="form-input"
                                                    placeholder="https://meet.google.com/xxx-xxxx-xxx"
                                                    value={reschedMeetingLink}
                                                    onChange={(e) => setReschedMeetingLink(e.target.value)}
                                                />
                                            </div>
                                        )}

                                        <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 }}>
                                            <div className="form-field">
                                                <label className="form-label">Interviewer Full Name</label>
                                                <input
                                                    type="text"
                                                    className="form-input"
                                                    placeholder="e.g. Vikramaditya Nair"
                                                    value={reschedInterviewerName}
                                                    onChange={(e) => setReschedInterviewerName(e.target.value)}
                                                />
                                            </div>

                                            <div className="form-field">
                                                <label className="form-label">Interviewer Email</label>
                                                <input
                                                    type="email"
                                                    className="form-input"
                                                    placeholder="e.g. interviewer@company.com"
                                                    value={reschedInterviewerEmail}
                                                    onChange={(e) => setReschedInterviewerEmail(e.target.value)}
                                                />
                                            </div>
                                        </div>
                                    </>
                                )}

                                <div className="form-field">
                                    <label className="form-label">Reason for Rescheduling *</label>
                                    <textarea
                                        rows={2}
                                        className="form-textarea"
                                        placeholder="e.g. Candidate requested slot change / Interviewer unavailable..."
                                        value={reschedReason}
                                        onChange={(e) => setReschedReason(e.target.value)}
                                        required
                                    />
                                </div>
                            </div>

                            <div className="modal-footer">
                                <button
                                    type="button"
                                    className="btn-secondary"
                                    onClick={() => setReschedModalOpen(false)}
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    className="btn-primary"
                                    disabled={isSubmittingResched
                                        || Boolean(reschedTargetSchedule && calculateTimeLeft(reschedTargetSchedule).isExpired)
                                        || reschedTargetSchedule?.can_reschedule === false}
                                >
                                    {isSubmittingResched && <Loader2 size={14} className="animate-spin" />}
                                    <span>Update Slot</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* FULL INTERVIEW DETAILS MODAL */}
            {detailModalOpen && selectedDetailSchedule && (
                <div className="modal-overlay" onClick={() => setDetailModalOpen(false)}>
                    <div
                        className="detail-modal-card"
                        onClick={(e) => e.stopPropagation()}
                        role="dialog"
                        aria-modal="true"
                    >
                        {/* Modal Header */}
                        <div className="modal-header">
                            <div style={{ display: "flex", alignItems: "center", gap: 12 }}>
                                <div className="detail-modal-icon">
                                    <FileText size={20} />
                                </div>
                                <div>
                                    <div style={{ display: "flex", alignItems: "center", gap: 8, flexWrap: "wrap" }}>
                                        <h3 className="modal-title" style={{ fontSize: 18 }}>
                                            {selectedDetailSchedule.interview_code}
                                        </h3>
                                        <span className={`round-pill ${selectedDetailSchedule.round_type}`}>
                                            {selectedDetailSchedule.round_type === "written" ? "HR Round 1" : `${selectedDetailSchedule.round_type} Round`}
                                        </span>
                                        <button
                                            type="button"
                                            className={`round-status-pill ${selectedDetailSchedule.round_status || "pending"}`}
                                            title={
                                                calculateTimeLeft(selectedDetailSchedule).isExpired
                                                    ? `This candidate round is auto-disabled after ${getScheduleDeadlineHours(selectedDetailSchedule)} hours.`
                                                    : canOpenTechnicalEvaluation(selectedDetailSchedule).allowed === false
                                                        ? canOpenTechnicalEvaluation(selectedDetailSchedule).message
                                                        : "Click to update round status"
                                            }
                                            onClick={() => {
                                                if (calculateTimeLeft(selectedDetailSchedule).isExpired) return;

                                                const techCheck = canOpenTechnicalEvaluation(selectedDetailSchedule);
                                                if (!techCheck.allowed) {
                                                    sweetAlert.warning(techCheck.message);
                                                    return;
                                                }

                                                setDetailModalOpen(false);
                                                handleOpenEvaluate(selectedDetailSchedule);
                                            }}
                                            disabled={
                                                calculateTimeLeft(selectedDetailSchedule).isExpired ||
                                                (selectedDetailSchedule.round_type === "technical" &&
                                                    !canOpenTechnicalEvaluation(selectedDetailSchedule).allowed)
                                            }
                                        >
                                            {calculateTimeLeft(selectedDetailSchedule).isExpired
                                                ? "⚠ Expired"
                                                : selectedDetailSchedule.round_status === "pass"
                                                    ? "✓ Passed"
                                                    : selectedDetailSchedule.round_status === "reject"
                                                        ? "✗ Rejected"
                                                        : selectedDetailSchedule.round_status === "on_hold"
                                                            ? "◷ On Hold"
                                                            : selectedDetailSchedule.round_status === "awaited"
                                                                ? "◷ Awaited"
                                                            : selectedDetailSchedule.round_status === "expired"
                                                                ? "⚠ Expired"
                                                                : "⏳ Pending"}
                                        </button>
                                    </div>
                                    <span style={{ fontSize: 12, color: "#64748b" }}>
                                        Attempt #{selectedDetailSchedule.attempt_number} &bull; Scheduled {formatDate(selectedDetailSchedule.scheduled_at)}
                                    </span>
                                </div>
                            </div>
                            <button
                                type="button"
                                className="modal-close-btn"
                                onClick={() => setDetailModalOpen(false)}
                                aria-label="Close details"
                            >
                                <X size={18} />
                            </button>
                        </div>

                        {/* Modal Body */}
                        <div className="detail-modal-body">
                            {isLoadingDetail && (
                                <div style={{ display: "flex", alignItems: "center", gap: 8, color: "#64748b", fontSize: 13 }}>
                                    <Loader2 size={16} className="animate-spin" />
                                    <span>Fetching updated details...</span>
                                </div>
                            )}

                            {/* Evaluation deadline countdown */}
                            <div className={`sla-countdown-banner ${calculateTimeLeft(selectedDetailSchedule).type}`}>
                                <div style={{ display: "flex", alignItems: "center", gap: 10 }}>
                                    <Clock size={20} />
                                    <div>
                                        <span className="sla-banner-title">
                                            {getScheduleDeadlineHours(selectedDetailSchedule)}-Hour Round Evaluation SLA Tracker
                                        </span>
                                        <div className="sla-banner-sub">
                                            Slot Time: <strong>{formatDate(selectedDetailSchedule.scheduled_at)}</strong>
                                            {" "}&bull; {getScheduleDeadlineHours(selectedDetailSchedule)}h Limit: <strong>{formatDate(getScheduleExpiresAt(selectedDetailSchedule))}</strong>
                                        </div>
                                    </div>
                                </div>
                                <div className="sla-banner-badge">
                                    {calculateTimeLeft(selectedDetailSchedule).text}
                                </div>
                            </div>

                            {/* Candidate & Job Info Grid */}
                            <div className="detail-grid">
                                <div className="detail-card">
                                    <h4 className="detail-card-title">
                                        <UserCheck size={15} />
                                        <span>Candidate Information</span>
                                    </h4>
                                    <div className="detail-fields">
                                        <div className="detail-field">
                                            <span className="df-label">Full Name</span>
                                            <span className="df-val highlight">
                                                {selectedDetailSchedule.application?.full_name || `${selectedDetailSchedule.application?.first_name || ""} ${selectedDetailSchedule.application?.last_name || ""}`}
                                            </span>
                                        </div>
                                        <div className="detail-field">
                                            <span className="df-label">Application Code</span>
                                            <span className="df-val mono">
                                                {selectedDetailSchedule.application?.application_code || "N/A"}
                                            </span>
                                        </div>
                                        <div className="detail-field">
                                            <span className="df-label">Email Address</span>
                                            <span className="df-val">
                                                {selectedDetailSchedule.application?.email ? (
                                                    <a href={`mailto:${selectedDetailSchedule.application.email}`} style={{ color: "#4f46e5" }}>
                                                        {selectedDetailSchedule.application.email}
                                                    </a>
                                                ) : "N/A"}
                                            </span>
                                        </div>
                                        <div className="detail-field">
                                            <span className="df-label">Phone</span>
                                            <span className="df-val">
                                                {selectedDetailSchedule.application?.phone || "N/A"}
                                            </span>
                                        </div>
                                        <div className="detail-field">
                                            <span className="df-label">Designation / Role</span>
                                            <span className="df-val">
                                                {selectedDetailSchedule.application?.designation?.name || "N/A"}
                                            </span>
                                        </div>
                                        <div className="detail-field">
                                            <span className="df-label">Department</span>
                                            <span className="df-val">
                                                {selectedDetailSchedule.application?.department?.name || "N/A"}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                {/* Schedule & Mode / Venue Card */}
                                <div className="detail-card">
                                    <h4 className="detail-card-title">
                                        <Calendar size={15} />
                                        <span>Schedule &amp; Mode / Venue</span>
                                    </h4>
                                    <div className="detail-fields">
                                        <div className="detail-field">
                                            <span className="df-label">Date &amp; Time</span>
                                            <span className="df-val highlight">
                                                {formatDate(selectedDetailSchedule.scheduled_at)}
                                            </span>
                                        </div>
                                        {selectedDetailSchedule.round_type !== "written" && selectedDetailSchedule.duration_minutes ? (
                                            <div className="detail-field">
                                                <span className="df-label">Duration</span>
                                                <span className="df-val">{selectedDetailSchedule.duration_minutes} minutes</span>
                                            </div>
                                        ) : (
                                            <div className="detail-field">
                                                <span className="df-label">Round Category</span>
                                                <span className="df-val" style={{ color: "#0284c7" }}>HR Evaluation</span>
                                            </div>
                                        )}
                                        <div className="detail-field">
                                            <span className="df-label">Meeting Mode</span>
                                            <span className="df-val" style={{ textTransform: "capitalize" }}>
                                                {selectedDetailSchedule.meeting_type || "Online"}
                                            </span>
                                        </div>
                                        <div className="detail-field">
                                            <span className="df-label">Schedule Status</span>
                                            <span className={`status-badge ${selectedDetailSchedule.status}`} style={{ width: "fit-content" }}>
                                                {selectedDetailSchedule.status}
                                            </span>
                                        </div>
                                        {selectedDetailSchedule.meeting_type === "online" && selectedDetailSchedule.meeting_link && (
                                            <div className="detail-field" style={{ gridColumn: "1 / -1" }}>
                                                <span className="df-label">Google Meet Link</span>
                                                <div style={{ display: "flex", alignItems: "center", gap: 10, marginTop: 4 }}>
                                                    <a
                                                        href={selectedDetailSchedule.meeting_link}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="join-meeting-btn"
                                                    >
                                                        <Video size={13} />
                                                        <span>Join Online Meet</span>
                                                    </a>
                                                    <span style={{ fontSize: 11, color: "#64748b", overflow: "hidden", textOverflow: "ellipsis" }}>
                                                        {selectedDetailSchedule.meeting_link}
                                                    </span>
                                                </div>
                                            </div>
                                        )}
                                        {selectedDetailSchedule.location && (
                                            <div className="detail-field" style={{ gridColumn: "1 / -1" }}>
                                                <span className="df-label">Location / Venue</span>
                                                <span className="df-val">{selectedDetailSchedule.location}</span>
                                            </div>
                                        )}
                                        <div className="detail-field" style={{ gridColumn: "1 / -1" }}>
                                            <span className="df-label">Interviewer / Panel</span>
                                            <span className="df-val">
                                                {selectedDetailSchedule.interviewer_name || "Talent Acquisition Team"}
                                                {selectedDetailSchedule.interviewer_email && ` (${selectedDetailSchedule.interviewer_email})`}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {detailLoadError ? (
                                <p className="round-evaluation-error" role="alert">{detailLoadError}</p>
                            ) : isLoadingDetail && !selectedDetailSchedule.round_evaluation_details ? (
                                <div className="round-evaluation-loading" role="status">
                                    <Loader2 size={18} className="animate-spin" />
                                    <span>Loading HR, Technical, and Management evaluations...</span>
                                </div>
                            ) : (
                            <section className="round-evaluation-section" aria-label="Round evaluation details">
                                <div className="round-evaluation-section-heading">
                                    <div>
                                        <span className="round-evaluation-eyebrow">Candidate assessment</span>
                                        <h4>Evaluation Details</h4>
                                    </div>
                                    <span className="round-evaluation-count">All 3 rounds</span>
                                </div>

                                <div className="round-evaluation-list">
                                    {INTERVIEW_EVALUATION_ROUNDS.map((round) => {
                                        const roundDetails = selectedDetailSchedule.round_evaluation_details?.[round.type];
                                        const roundSchedule = roundDetails?.schedule;
                                        const evaluation = roundDetails?.evaluation;
                                        const status = evaluation?.decision || evaluation?.result;
                                        const resultLabel = getRoundResultLabel(status)
                                            || (status ? status.replace(/_/g, " ") : "Not evaluated");
                                        const answers = Array.isArray(evaluation?.answers) ? evaluation.answers : [];

                                        return (
                                            <article className={`round-evaluation-card ${round.type}`} key={round.type}>
                                                <header className="round-evaluation-header">
                                                    <div className="round-evaluation-title">
                                                        <span className="round-number">{round.label}</span>
                                                        <div>
                                                            <h5>{round.name}</h5>
                                                            <span>
                                                                {roundSchedule
                                                                    ? `Attempt #${roundSchedule.attempt_number || 1} · ${formatDate(roundSchedule.scheduled_at)}`
                                                                    : "No interview scheduled"}
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <span className={`round-evaluation-status ${status || "pending"}`}>
                                                        {resultLabel}
                                                    </span>
                                                </header>

                                                {evaluation ? (
                                                    <div className="round-evaluation-content">
                                                        <div className="round-evaluation-meta">
                                                            <div>
                                                                <span>Evaluator</span>
                                                                <strong>{evaluation.evaluator_name || "—"}</strong>
                                                            </div>
                                                            <div>
                                                                <span>Score</span>
                                                                <strong>
                                                                    {evaluation.score !== null && evaluation.score !== undefined
                                                                        ? Number(evaluation.score).toFixed(1)
                                                                        : "—"}
                                                                </strong>
                                                            </div>
                                                            <div>
                                                                <span>Evaluated</span>
                                                                <strong>{formatDate(evaluation.evaluated_at)}</strong>
                                                            </div>
                                                        </div>

                                                        {answers.length > 0 ? (
                                                            <div className="round-answer-list">
                                                                {answers.map((answer, index) => {
                                                                    const rating = Math.max(
                                                                        0,
                                                                        Math.min(3, Math.trunc(Number(answer.rating) || 0))
                                                                    );

                                                                    return (
                                                                        <article className="round-answer-card" key={`${round.type}-${index}`}>
                                                                            <div className="round-answer-heading">
                                                                                <strong>
                                                                                    <span>Q{index + 1}</span>
                                                                                    {answer.question_text}
                                                                                </strong>
                                                                                {answer.rating !== null && answer.rating !== undefined && (
                                                                                    <span
                                                                                        className="round-answer-rating"
                                                                                        role="img"
                                                                                        aria-label={`${rating} out of 3 stars`}
                                                                                    >
                                                                                        <span aria-hidden="true">
                                                                                            {"★".repeat(rating)}{"☆".repeat(3 - rating)}
                                                                                        </span>
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                            <div className="round-answer-response">
                                                                                <span>Answer</span>
                                                                                <p>{answer.answer || "No answer was recorded."}</p>
                                                                            </div>
                                                                        </article>
                                                                    );
                                                                })}
                                                            </div>
                                                        ) : (
                                                            <p className="round-evaluation-empty">
                                                                {round.type === "final"
                                                                    ? "Management decisions are recorded as an overall assessment rather than question-by-question answers."
                                                                    : "No question-by-question answers were recorded for this round."}
                                                            </p>
                                                        )}

                                                        {(evaluation.feedback
                                                            || evaluation.candidate_suitability
                                                            || evaluation.strengths
                                                            || evaluation.concerns
                                                            || evaluation.salary_recommendation) && (
                                                            <div className="round-evaluation-summary">
                                                                {evaluation.feedback && (
                                                                    <div>
                                                                        <span>Overall Remarks</span>
                                                                        <p>{evaluation.feedback}</p>
                                                                    </div>
                                                                )}
                                                                {evaluation.candidate_suitability && (
                                                                    <div>
                                                                        <span>Candidate Suitability</span>
                                                                        <p>{evaluation.candidate_suitability}</p>
                                                                    </div>
                                                                )}
                                                                {evaluation.strengths && (
                                                                    <div>
                                                                        <span>Strengths</span>
                                                                        <p>{evaluation.strengths}</p>
                                                                    </div>
                                                                )}
                                                                {evaluation.concerns && (
                                                                    <div>
                                                                        <span>Concerns</span>
                                                                        <p>{evaluation.concerns}</p>
                                                                    </div>
                                                                )}
                                                                {evaluation.salary_recommendation && (
                                                                    <div>
                                                                        <span>Salary Recommendation</span>
                                                                        <p>{evaluation.salary_recommendation}</p>
                                                                    </div>
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <p className="round-evaluation-empty">
                                                        {roundSchedule
                                                            ? "This interview round has not been evaluated yet."
                                                            : "This interview round has not been scheduled yet."}
                                                    </p>
                                                )}
                                            </article>
                                        );
                                    })}
                                </div>
                            </section>
                            )}
                        </div>

                        {/* Modal Footer */}
                        <div className="modal-footer">
                            <button
                                type="button"
                                className="btn-secondary"
                                onClick={() => setDetailModalOpen(false)}
                            >
                                Close
                            </button>
                            {(() => {
                                const detailCandidate = schedules.find(
                                    (c) => c.application_id === selectedDetailSchedule.application_id
                                );
                                const isDetailDossierDisabled = detailCandidate
                                    ? hasUnevaluatedScheduledRound(detailCandidate)
                                    : !isRoundEvaluated(selectedDetailSchedule);

                                return (
                                    <button
                                        type="button"
                                        className="btn-secondary"
                                        disabled={isDetailDossierDisabled}
                                        title={isDetailDossierDisabled
                                            ? "Evaluate all scheduled rounds before opening the Candidate Dossier"
                                            : "Open Candidate Dossier"}
                                        onClick={() => {
                                            setDetailModalOpen(false);
                                            navigateTo(
                                                `/company/hiring-process/interviews/schedule?application_id=${selectedDetailSchedule.application_id}`
                                            );
                                        }}
                                    >
                                        <UserCheck size={14} />
                                        <span>Dossier</span>
                                    </button>
                                );
                            })()}
                            {selectedDetailSchedule.round_type !== "written" && (
                                <button
                                    type="button"
                                    className="btn-secondary"
                                    disabled={calculateTimeLeft(selectedDetailSchedule).isExpired || selectedDetailSchedule.can_reschedule === false}
                                    title={calculateTimeLeft(selectedDetailSchedule).isExpired
                                        ? `Rescheduling is not allowed after the ${getScheduleDeadlineHours(selectedDetailSchedule)}-hour deadline.`
                                        : selectedDetailSchedule.can_reschedule === false
                                            ? "This interview cannot be rescheduled again."
                                            : "Reschedule this interview slot"}
                                    onClick={() => {
                                        setDetailModalOpen(false);
                                        handleOpenReschedule(selectedDetailSchedule);
                                    }}
                                >
                                    <CalendarSync size={14} />
                                    <span>Reschedule Slot</span>
                                </button>
                            )}
                            {!calculateTimeLeft(selectedDetailSchedule).isExpired && selectedDetailSchedule.status !== "completed" && (
                                <button
                                    type="button"
                                    className="btn-primary"
                                    disabled={!canOpenRoundEvaluation(
                                        selectedDetailSchedule,
                                        selectedDetailSchedule.round_type,
                                        getEvaluationRoundLabel(selectedDetailSchedule.round_type)
                                    ).allowed}
                                    title={
                                        !canOpenRoundEvaluation(
                                            selectedDetailSchedule,
                                            selectedDetailSchedule.round_type,
                                            getEvaluationRoundLabel(selectedDetailSchedule.round_type)
                                        ).allowed
                                            ? canOpenRoundEvaluation(
                                                selectedDetailSchedule,
                                                selectedDetailSchedule.round_type,
                                                getEvaluationRoundLabel(selectedDetailSchedule.round_type)
                                            ).message
                                            : undefined
                                    }
                                    onClick={() => {
                                        const timeCheck = canOpenRoundEvaluation(
                                            selectedDetailSchedule,
                                            selectedDetailSchedule.round_type,
                                            getEvaluationRoundLabel(selectedDetailSchedule.round_type)
                                        );
                                        if (!timeCheck.allowed) {
                                            sweetAlert.warning(timeCheck.message);
                                            return;
                                        }
                                        setDetailModalOpen(false);
                                        handleOpenEvaluate(selectedDetailSchedule);
                                    }}
                                >
                                    <CheckCircle2 size={14} />
                                    <span>Evaluate</span>
                                </button>
                            )}
                        </div>
                    </div>
                </div>
            )}

            {loiModalOpen && (
                <div
                    className="modal-overlay"
                    onMouseDown={(event) => {
                        if (event.target === event.currentTarget && !isSubmittingLoi) {
                            setLoiModalOpen(false);
                        }
                    }}
                >
                    <section
                        className="modal-card loi-request-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="loi-request-title"
                    >
                        <header className="modal-header">
                            <div>
                                <h2 className="modal-title" id="loi-request-title">LOI Permission Request</h2>
                                <p className="loi-modal-subtitle">
                                    {isInternLoi
                                        ? "Submit the proposed internship terms and start date for Company Admin approval."
                                        : "Submit the proposed salary and joining date for Company Admin approval."}
                                </p>
                            </div>
                            <button
                                type="button"
                                className="modal-close-btn"
                                aria-label="Close LOI permission request"
                                disabled={isSubmittingLoi}
                                onClick={() => setLoiModalOpen(false)}
                            >
                                <X size={18} />
                            </button>
                        </header>

                        {isLoadingLoiModal ? (
                            <div className="loi-modal-loading">
                                <Loader2 size={20} className="animate-spin" />
                                <span>Loading candidate and approval details…</span>
                            </div>
                        ) : (
                            <form onSubmit={handleSubmitLoiPermission}>
                                <div className="modal-body">
                                    <div className="loi-candidate-summary">
                                        <strong>{loiCandidateData?.candidate?.name || "Candidate"}</strong>
                                        <span>{loiCandidateData?.candidate?.email || "No candidate email"}</span>
                                        <span>
                                            {loiCandidateData?.candidate?.designation || "Role not specified"}
                                            {loiCandidateData?.candidate?.department
                                                ? ` · ${loiCandidateData.candidate.department}`
                                                : ""}
                                        </span>
                                    </div>

                                    {loiCandidateData?.management_remarks && (
                                        <div className="loi-management-remarks">
                                            <strong>Management Round 3 remarks</strong>
                                            <p>{loiCandidateData.management_remarks}</p>
                                        </div>
                                    )}

                                    <div className="loi-form-grid">
                                        {isInternLoi ? (
                                            <>
                                                <div className="form-field">
                                                    <label className="form-label" htmlFor="loi-stipend-amount">
                                                        Stipend Amount (INR) <span className="hr-required-mark">*</span>
                                                    </label>
                                                    <input
                                                        id="loi-stipend-amount"
                                                        className="form-input"
                                                        type="number"
                                                        min="0.01"
                                                        step="0.01"
                                                        value={loiStipendAmount}
                                                        onChange={(event) => setLoiStipendAmount(event.target.value)}
                                                        required
                                                    />
                                                </div>
                                                <div className="form-field">
                                                    <label className="form-label" htmlFor="loi-stipend-period">
                                                        Stipend Period <span className="hr-required-mark">*</span>
                                                    </label>
                                                    <select
                                                        id="loi-stipend-period"
                                                        className="form-input"
                                                        value={loiStipendPeriod}
                                                        onChange={(event) => setLoiStipendPeriod(event.target.value)}
                                                        required
                                                    >
                                                        <option value="month">Month</option>
                                                        <option value="week">Week</option>
                                                        <option value="day">Day</option>
                                                    </select>
                                                </div>
                                                <div className="form-field">
                                                    <label className="form-label" htmlFor="loi-internship-duration">
                                                        Internship Duration <span className="hr-required-mark">*</span>
                                                    </label>
                                                    <input
                                                        id="loi-internship-duration"
                                                        className="form-input"
                                                        type="text"
                                                        maxLength={100}
                                                        value={loiInternshipDuration}
                                                        onChange={(event) => setLoiInternshipDuration(event.target.value)}
                                                        required
                                                    />
                                                </div>
                                                <div className="form-field">
                                                    <label className="form-label" htmlFor="loi-reporting-manager">
                                                        Reporting Supervisor <span className="hr-required-mark">*</span>
                                                    </label>
                                                    <input
                                                        id="loi-reporting-manager"
                                                        className="form-input"
                                                        type="text"
                                                        maxLength={150}
                                                        value={loiReportingManager}
                                                        onChange={(event) => setLoiReportingManager(event.target.value)}
                                                        required
                                                    />
                                                </div>
                                            </>
                                        ) : (
                                            <div className="form-field">
                                                <label className="form-label" htmlFor="loi-proposed-ctc">
                                                    Proposed Annual Salary (INR) <span className="hr-required-mark">*</span>
                                                </label>
                                                <input
                                                    id="loi-proposed-ctc"
                                                    className="form-input"
                                                    type="number"
                                                    min="0.01"
                                                    step="0.01"
                                                    value={loiProposedCtc}
                                                    onChange={(event) => setLoiProposedCtc(event.target.value)}
                                                    required
                                                />
                                            </div>
                                        )}
                                        <div className="form-field">
                                            <label className="form-label" id="loi-joining-date-label">
                                                Date of Joining <span className="hr-required-mark">*</span>
                                            </label>
                                            <div className="loi-date-picker">
                                                <button
                                                    id="loi-joining-date"
                                                    type="button"
                                                    className={`loi-date-trigger ${showLoiDatePicker ? "active" : ""}`}
                                                    aria-labelledby="loi-joining-date-label"
                                                    aria-haspopup="dialog"
                                                    aria-expanded={showLoiDatePicker}
                                                    aria-required="true"
                                                    onClick={() => setShowLoiDatePicker((visible) => !visible)}
                                                >
                                                    <CalendarCheck size={16} />
                                                    <span>{formatLoiDateLabel(loiJoiningDate)}</span>
                                                </button>
                                                {showLoiDatePicker && (
                                                    <div className="loi-calendar-popover" role="dialog" aria-label="Select date of joining">
                                                        <div className="loi-calendar-header">
                                                            <button
                                                                type="button"
                                                                aria-label="Previous month"
                                                                onClick={() => setLoiCalendarMonth((month) => new Date(month.getFullYear(), month.getMonth() - 1, 1))}
                                                            >
                                                                ‹
                                                            </button>
                                                            <strong>
                                                                {loiCalendarMonth.toLocaleDateString("en-US", { month: "long", year: "numeric" })}
                                                            </strong>
                                                            <button
                                                                type="button"
                                                                aria-label="Next month"
                                                                onClick={() => setLoiCalendarMonth((month) => new Date(month.getFullYear(), month.getMonth() + 1, 1))}
                                                            >
                                                                ›
                                                            </button>
                                                        </div>
                                                        <div className="loi-calendar-weekdays">
                                                            {["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"].map((day) => (
                                                                <span key={day}>{day}</span>
                                                            ))}
                                                        </div>
                                                        <div className="loi-calendar-grid">
                                                            {getLoiCalendarDays().map((day, index) => {
                                                                const dateValue = day
                                                                    ? `${loiCalendarMonth.getFullYear()}-${String(loiCalendarMonth.getMonth() + 1).padStart(2, "0")}-${String(day).padStart(2, "0")}`
                                                                    : "";
                                                                const today = new Date();
                                                                const todayValue = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, "0")}-${String(today.getDate()).padStart(2, "0")}`;

                                                                return (
                                                                    <button
                                                                        type="button"
                                                                        key={`${day || "blank"}-${index}`}
                                                                        className={day && loiJoiningDate === dateValue ? "selected" : ""}
                                                                        disabled={!day || dateValue < todayValue}
                                                                        onClick={() => selectLoiCalendarDate(day)}
                                                                         required
                                                                    >
                                                                        {day || ""}
                                                                       
                                                                    </button>
                                                                );
                                                            })}
                                                        </div>
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="form-field">
                                        <label className="form-label" htmlFor="loi-compensation-details">
                                            Compensation Details
                                        </label>
                                        <textarea
                                            id="loi-compensation-details"
                                            className="form-textarea"
                                            rows={3}
                                            value={loiCompensationDetails}
                                            onChange={(event) => setLoiCompensationDetails(event.target.value)}
                                            placeholder="Optional details about the salary structure or benefits"
                                        />
                                    </div>

                                    <div className="form-field">
                                        <label className="form-label" htmlFor="loi-request-remarks">
                                            Request Remarks <span className="hr-required-mark">*</span>
                                        </label>
                                        <textarea
                                            id="loi-request-remarks"
                                            className="form-textarea"
                                            rows={3}
                                            value={loiRequestRemarks}
                                            onChange={(event) => setLoiRequestRemarks(event.target.value)}
                                            placeholder="Add context for the Company Admin reviewing this request"
                                            required
                                        />
                                    </div>

                                    {loiPreviousApprovals.length > 0 && (
                                        <section className="loi-previous-requests">
                                            <h3>Previous LOI Requests</h3>
                                            {loiPreviousApprovals.map((approval) => (
                                                <div className="loi-previous-request" key={approval.id}>
                                                    <span className={`loi-status-pill ${approval.status}`}>
                                                        {approval.status.replaceAll("_", " ")}
                                                    </span>
                                                    <span>
                                                        {approval.employment_type?.toLowerCase().includes("intern")
                                                            ? `INR ${Number(approval.stipend_amount || 0).toLocaleString("en-IN")} per ${approval.stipend_period || "period"} · ${approval.internship_duration || "duration not set"}`
                                                            : `INR ${Number(approval.proposed_ctc || 0).toLocaleString("en-IN")}`}
                                                        {" · "}
                                                        Joining {approval.proposed_joining_date || "not set"}
                                                    </span>
                                                    {approval.rejection_remarks && (
                                                        <small>{approval.rejection_remarks}</small>
                                                    )}
                                                </div>
                                            ))}
                                        </section>
                                    )}
                                </div>

                                <div className="modal-footer">
                                    <button
                                        type="button"
                                        className="btn-secondary"
                                        disabled={isSubmittingLoi}
                                        onClick={() => setLoiModalOpen(false)}
                                    >
                                        Cancel
                                    </button>
                                    <button type="submit" className="btn-primary" disabled={isSubmittingLoi}>
                                        {isSubmittingLoi
                                            ? <Loader2 size={15} className="animate-spin" />
                                            : <ShieldCheck size={15} />}
                                        <span>{isSubmittingLoi ? "Submitting…" : "Request Permission"}</span>
                                    </button>
                                </div>
                            </form>
                        )}
                    </section>
                </div>
            )}

            {loiPreviewModalOpen && (
                <div
                    className="modal-overlay"
                    onMouseDown={(event) => {
                        if (event.target === event.currentTarget && !isSendingLoi) {
                            setLoiPreviewModalOpen(false);
                        }
                    }}
                >
                    <section
                        className="modal-card loi-preview-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="loi-preview-title"
                    >
                        <header className="modal-header">
                            <div>
                                <h2 className="modal-title" id="loi-preview-title">Review Final Offer Email</h2>
                                <p className="loi-modal-subtitle">
                                    Check the approved terms and onboarding checklist before emailing the candidate.
                                </p>
                            </div>
                            <button
                                type="button"
                                className="modal-close-btn"
                                aria-label="Close offer preview"
                                disabled={isSendingLoi}
                                onClick={() => setLoiPreviewModalOpen(false)}
                            >
                                <X size={18} />
                            </button>
                        </header>

                        {isLoadingLoiPreview || !loiPreviewData ? (
                            <div className="loi-modal-loading">
                                <Loader2 size={20} className="animate-spin" />
                                <span>Preparing the approved offer preview…</span>
                            </div>
                        ) : (
                            <>
                                <div className="loi-preview-summary">
                                    <div><span>Candidate</span><strong>{loiPreviewData.candidate?.name || "—"}</strong></div>
                                    <div><span>Email</span><strong>{loiPreviewData.candidate?.email || "—"}</strong></div>
                                    <div>
                                        <span>{loiPreviewData.approval?.employment_type?.toLowerCase().includes("intern") ? "Approved Stipend" : "Approved Annual Salary"}</span>
                                        <strong>{loiPreviewData.approval?.employment_type?.toLowerCase().includes("intern")
                                            ? `INR ${Number(loiPreviewData.approval?.stipend_amount || 0).toLocaleString("en-IN")} per ${loiPreviewData.approval?.stipend_period || "period"}`
                                            : `INR ${Number(loiPreviewData.approval?.approved_ctc || 0).toLocaleString("en-IN")}`}</strong>
                                    </div>
                                    <div><span>Joining Date</span><strong>{loiPreviewData.approval?.approved_joining_date || "—"}</strong></div>
                                </div>
                                <div className="loi-email-preview">
                                    <iframe
                                        title="Candidate offer email preview"
                                        srcDoc={loiPreviewData.offer?.rendered_html || ""}
                                        sandbox=""
                                    />
                                </div>
                                <div className="modal-footer">
                                    <button
                                        type="button"
                                        className="btn-secondary"
                                        disabled={isSendingLoi}
                                        onClick={() => setLoiPreviewModalOpen(false)}
                                    >
                                        Cancel
                                    </button>
                                    <button
                                        type="button"
                                        className="btn-primary"
                                        disabled={isSendingLoi || Boolean(loiPreviewData.approval?.loi_sent_at)}
                                        onClick={handleSendFinalLoi}
                                    >
                                        {isSendingLoi
                                            ? <Loader2 size={15} className="animate-spin" />
                                            : <Send size={15} />}
                                        <span>{isSendingLoi ? "Sending…" : "Send Offer to Candidate"}</span>
                                    </button>
                                </div>
                            </>
                        )}
                    </section>
                </div>
            )}

            {loiHistoryModalOpen && (
                <div
                    className="modal-overlay"
                    onMouseDown={(event) => {
                        if (event.target === event.currentTarget && !verifyingDocId) {
                            setLoiHistoryModalOpen(false);
                        }
                    }}
                >
                    <section
                        className="modal-card loi-history-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="loi-history-title"
                    >
                        <header className="modal-header">
                            <div>
                                <h2 className="modal-title" id="loi-history-title">LOI &amp; Onboarding Documents</h2>
                                <p className="loi-modal-subtitle">
                                    {loiHistoryData?.candidate?.name || "Candidate"} · {loiHistoryData?.candidate?.email || "No email"}
                                </p>
                            </div>
                            <button
                                type="button"
                                className="modal-close-btn"
                                aria-label="Close LOI history"
                                onClick={() => setLoiHistoryModalOpen(false)}
                            >
                                <X size={18} />
                            </button>
                        </header>

                        {isLoadingLoiHistory || !loiHistoryData ? (
                            <div className="loi-modal-loading">
                                <Loader2 size={20} className="animate-spin" />
                                <span>Loading approval and document history…</span>
                            </div>
                        ) : (
                            <div className="modal-body loi-history-body">
                                <section className="loi-history-section">
                                    <h3>Permission Requests</h3>
                                    {loiHistoryData.approvals?.length ? loiHistoryData.approvals.map((approval) => (
                                        <article className="loi-history-card" key={approval.id}>
                                            <div className="loi-history-card-header">
                                                <strong>Request #{approval.id}</strong>
                                                <span className={`loi-status-pill ${approval.status}`}>
                                                    {approval.status.replaceAll("_", " ")}
                                                </span>
                                            </div>
                                            <div className="loi-history-grid">
                                                <span>{approval.employment_type?.toLowerCase().includes("intern") ? "Proposed stipend" : "Proposed salary"}</span>
                                                <strong>{approval.employment_type?.toLowerCase().includes("intern")
                                                    ? `INR ${Number(approval.stipend_amount || 0).toLocaleString("en-IN")} per ${approval.stipend_period || "period"}`
                                                    : `INR ${Number(approval.proposed_ctc || 0).toLocaleString("en-IN")}`}</strong>
                                                {approval.employment_type?.toLowerCase().includes("intern") && (
                                                    <>
                                                        <span>Internship duration</span><strong>{approval.internship_duration || "—"}</strong>
                                                        <span>Reporting supervisor</span><strong>{approval.reporting_manager || "—"}</strong>
                                                    </>
                                                )}
                                                <span>Joining date</span><strong>{approval.proposed_joining_date || "—"}</strong>
                                                <span>Requested by</span><strong>{approval.requester_name || "—"}</strong>
                                                <span>Admin review</span><strong>{approval.approved_by_name || approval.rejected_by_name || "Pending"}</strong>
                                                <span>Offer email</span><strong>{approval.loi_sent_at ? formatDate(approval.loi_sent_at) : "Not sent"}</strong>
                                            </div>
                                            {(approval.approval_remarks || approval.rejection_remarks) && (
                                                <p className="loi-history-remarks">
                                                    {approval.approval_remarks || approval.rejection_remarks}
                                                </p>
                                            )}
                                            {approval.email_logs?.length > 0 && (
                                                <details className="loi-email-log">
                                                    <summary>Email delivery status</summary>
                                                    {approval.email_logs.map((log, index) => (
                                                        <p key={`${approval.id}-email-${index}`}>
                                                            {log.event_type.replaceAll("_", " ")} → {log.recipient} · {log.status}
                                                        </p>
                                                    ))}
                                                </details>
                                            )}
                                        </article>
                                    )) : (
                                        <p className="loi-empty-state">No LOI permission requests yet.</p>
                                    )}
                                </section>

                                <section className="loi-history-section">
                                    <h3>Candidate Documents</h3>
                                    {loiHistoryData.documents?.length ? loiHistoryData.documents.map((document) => (
                                        <article className="loi-document-card" key={document.id}>
                                            <div>
                                                <strong>{document.document_type.replaceAll("-", " ")}</strong>
                                                <span>{document.original_name}</span>
                                                {document.verification_remarks && <small>{document.verification_remarks}</small>}
                                            </div>
                                            <span className={`loi-status-pill ${document.verification_status}`}>
                                                {document.verification_status.replaceAll("_", " ")}
                                            </span>
                                            <div className="loi-document-actions">
                                                <button
                                                    type="button"
                                                    className="btn-secondary"
                                                    onClick={() => handleDownloadCandidateDoc(document.id, document.original_name)}
                                                >
                                                    <Download size={14} /> Download
                                                </button>
                                                {document.verification_status !== "verified" && (
                                                    <button
                                                        type="button"
                                                        className="btn-primary"
                                                        disabled={Boolean(verifyingDocId)}
                                                        onClick={() => handleVerifyDocument(document.id, "verified")}
                                                    >
                                                        {verifyingDocId === document.id
                                                            ? <Loader2 size={14} className="animate-spin" />
                                                            : <Check size={14} />}
                                                        Verify
                                                    </button>
                                                )}
                                                {document.verification_status !== "rejected" && (
                                                    <button
                                                        type="button"
                                                        className="btn-secondary loi-reject-document"
                                                        disabled={Boolean(verifyingDocId)}
                                                        onClick={() => handleVerifyDocument(document.id, "rejected")}
                                                    >
                                                        <XCircle size={14} /> Reject
                                                    </button>
                                                )}
                                            </div>
                                        </article>
                                    )) : (
                                        <p className="loi-empty-state">The candidate has not uploaded documents yet.</p>
                                    )}
                                </section>

                                <div className="modal-footer loi-history-footer">
                                    <button
                                        type="button"
                                        className="btn-secondary"
                                        onClick={() => setLoiHistoryModalOpen(false)}
                                    >
                                        Close
                                    </button>
                                </div>
                            </div>
                        )}
                    </section>
                </div>
            )}
        </div>
    );
}