import React, { useCallback, useEffect, useState } from "react";
import {
    CalendarDays,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Download,
    Eye,
    FileText,
    Filter,
    Loader2,
    Mail,
    PauseCircle,
    RefreshCw,
    RotateCcw,
    Search,
    Send,
    ShieldCheck,
    Users,
    X,
    XCircle,
} from "lucide-react";

import api from "../../../../services/api";
import sweetAlert from "../../../../utils/sweetAlert";
import "./BgvCandidates.css";

const PAGE_SIZE = 15;
const BGV_STATUSES = [
    { value: "pending", label: "Pending" },
    { value: "in_progress", label: "In Progress" },
    { value: "on_hold", label: "On Hold" },
    { value: "approved", label: "Approved" },
    { value: "rejected", label: "Rejected" },
];

const emptyStats = {
    total: 0,
    pending: 0,
    in_progress: 0,
    on_hold: 0,
    approved: 0,
    rejected: 0,
};

const emptyFilters = {
    department_id: "",
    designation_id: "",
    candidate: "",
    bgv_status: "",
};

const getStoredCompany = () => {
    try {
        const raw =
            localStorage.getItem("active_company")
            || sessionStorage.getItem("active_company");

        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
};

const getRouteCompanyId = () => new URLSearchParams(window.location.search).get("company_id");

const formatDate = (dateString) => {
    if (!dateString) return "N/A";

    const date = new Date(`${dateString}`.includes("T") ? dateString : `${dateString}T00:00:00`);
    return Number.isNaN(date.getTime())
        ? "N/A"
        : date.toLocaleDateString("en-IN", {
            year: "numeric",
            month: "short",
            day: "numeric",
        });
};

const formatDateTime = (dateString) => {
    if (!dateString) return "N/A";

    const date = new Date(dateString);
    return Number.isNaN(date.getTime())
        ? "N/A"
        : date.toLocaleString("en-IN", {
            year: "numeric",
            month: "short",
            day: "numeric",
            hour: "2-digit",
            minute: "2-digit",
        });
};

const formatCurrency = (amount, currency = "INR") => {
    if (amount === null || amount === undefined || amount === "") return "N/A";
    const numeric = Number(amount);
    if (Number.isNaN(numeric)) return String(amount);

    return `₹${numeric.toLocaleString("en-IN", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })} ${currency || "INR"}`;
};

const formatCountdown = (expiresAtIso, nowMs) => {
    if (!expiresAtIso) return null;
    const expiresMs = new Date(expiresAtIso).getTime();
    if (Number.isNaN(expiresMs)) return null;

    const diffSeconds = Math.floor((expiresMs - nowMs) / 1000);
    if (diffSeconds <= 0) {
        return { expired: true, label: "Expired" };
    }

    const hours = Math.floor(diffSeconds / 3600);
    const minutes = Math.floor((diffSeconds % 3600) / 60);
    const paddedHours = String(hours).padStart(2, "0");
    const paddedMinutes = String(minutes).padStart(2, "0");

    return {
        expired: false,
        label: `${paddedHours}h ${paddedMinutes}m left`,
    };
};

const formatDaysRemaining = (daysRemaining) => {
    if (daysRemaining === null || daysRemaining === undefined) return "N/A";
    if (daysRemaining < 0) return `Overdue (${Math.abs(daysRemaining)}d)`;
    if (daysRemaining === 0) return "Today (0 days)";
    if (daysRemaining === 1) return "1 day";
    return `${daysRemaining} days`;
};

const formatStatus = (value) => {
    if (!value || value === "not_scheduled") return "Not scheduled";

    return value
        .split("_")
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(" ");
};

const StatusBadge = ({ status, type = "bgv", label = null }) => (
    <span className={`bgv-status-badge bgv-status-badge--${type}-${status || "unknown"}`}>
        {label || formatStatus(status)}
    </span>
);

const getCandidateStageBadge = (candidate, isDocumentExpired) => {
    if (candidate.offer_letter_response_status === "accepted") {
        return { status: "accepted", type: "offer", label: "Offer Accepted" };
    }
    if (candidate.offer_letter_response_status === "declined") {
        return { status: "declined", type: "offer", label: "Offer Declined" };
    }
    if (candidate.offer_letter_response_status === "acceptance_expired") {
        return { status: "acceptance_expired", type: "offer", label: "No Response — Expired" };
    }

    const offerStatus = candidate.offer_letter_status;
    if (offerStatus === "sent") {
        return { status: "sent", type: "offer", label: "Offer Sent" };
    }
    if (offerStatus === "queued") {
        return { status: "queued", type: "offer", label: "Sending Offer" };
    }
    if (offerStatus === "failed") {
        return { status: "failed", type: "offer", label: "Offer Failed" };
    }
    if (offerStatus === "eligible") {
        return { status: "eligible", type: "offer", label: "Offer" };
    }
    if (offerStatus === "overdue") {
        return { status: "overdue", type: "offer", label: "Not Sent on Time" };
    }
    if (candidate.bgv_status === "approved") {
        return { status: "approved", type: "bgv", label: "Approved" };
    }
    if (candidate.bgv_status === "rejected") {
        return { status: "rejected", type: "bgv", label: "Rejected" };
    }
    if (candidate.bgv_status === "on_hold") {
        return { status: "on_hold", type: "bgv", label: "On Hold" };
    }
    const docStatus = candidate.document_submission_status;
    if (candidate.bgv_status === "in_progress" || docStatus === "received" || docStatus === "submitted") {
        return { status: "in_progress", type: "bgv", label: "In Progress" };
    }
    if (docStatus === "correction_requested") {
        return { status: "correction_requested", type: "document", label: "Correction Requested" };
    }
    if (isDocumentExpired) {
        return { status: "expired", type: "document", label: "Link Expired" };
    }
    return { status: "pending", type: "bgv", label: "Pending" };
};

function BgvCandidates({ navigateTo, company }) {
    const activeCompanyId = getRouteCompanyId() || company?.id || getStoredCompany()?.id || "";
    const [companyId, setCompanyId] = useState(activeCompanyId ? String(activeCompanyId) : "");
    const [filters, setFilters] = useState(emptyFilters);
    const [appliedFilters, setAppliedFilters] = useState(emptyFilters);
    const [filterOptions, setFilterOptions] = useState({
        companies: [],
        departments: [],
        designations: [],
    });
    const [candidates, setCandidates] = useState([]);
    const [stats, setStats] = useState(emptyStats);
    const [pagination, setPagination] = useState({
        current_page: 1,
        last_page: 1,
        total: 0,
    });
    const [currentPage, setCurrentPage] = useState(1);
    const [isLoading, setIsLoading] = useState(true);
    const [nowMs, setNowMs] = useState(() => Date.now());
    const [offerModal, setOfferModal] = useState({
        open: false,
        mode: "send",
        loading: false,
        sending: false,
        approvalId: null,
        data: null,
    });
    const [offerHistory, setOfferHistory] = useState({
        open: false,
        loading: false,
        approvalId: null,
        candidateName: "",
        entries: [],
    });

    useEffect(() => {
        const timer = window.setInterval(() => {
            setNowMs(Date.now());
        }, 15000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => {
        if (activeCompanyId) {
            setCompanyId(String(activeCompanyId));
        }
    }, [activeCompanyId]);

    const loadCandidates = useCallback(async (page = 1) => {
        setIsLoading(true);

        try {
            const selectedCompanyId = companyId || activeCompanyId;
            const headers = selectedCompanyId
                ? { "X-Company-Id": String(selectedCompanyId) }
                : {};
            const params = {
                page,
                per_page: PAGE_SIZE,
                ...appliedFilters,
            };

            if (selectedCompanyId) {
                params.company_id = selectedCompanyId;
            }

            Object.keys(params).forEach((key) => {
                if (params[key] === "") {
                    delete params[key];
                }
            });

            const response = await api.get("/company/hiring-process/bgv", {
                params,
                headers,
            });

            if (response.data?.success) {
                setCandidates(response.data.data || []);
                setStats(response.data.stats || emptyStats);
                setPagination(response.data.pagination || {
                    current_page: 1,
                    last_page: 1,
                    total: 0,
                });
                setFilterOptions(response.data.filters || {
                    companies: [],
                    departments: [],
                    designations: [],
                });
            } else {
                throw new Error(response.data?.message || "Unable to load BGV candidates.");
            }
        } catch (error) {
            console.error("Unable to load BGV candidates:", error);
            sweetAlert.error(error.response?.data?.message || "Unable to load BGV candidates.");
            setCandidates([]);
            setStats(emptyStats);
            setPagination({ current_page: 1, last_page: 1, total: 0 });
        } finally {
            setIsLoading(false);
        }
    }, [activeCompanyId, appliedFilters, companyId]);

    useEffect(() => {
        loadCandidates(currentPage);
    }, [currentPage, loadCandidates]);

    const updateFilter = (key, value) => {
        setFilters((previous) => ({ ...previous, [key]: value }));
    };

    const applyFilters = (event) => {
        event.preventDefault();
        setCurrentPage(1);
        setAppliedFilters({ ...filters });
    };

    const resetFilters = () => {
        setFilters(emptyFilters);
        setAppliedFilters({ ...emptyFilters });
        if (activeCompanyId) {
            setCompanyId(String(activeCompanyId));
        }
        setCurrentPage(1);
    };

    const selectStatus = (status) => {
        const nextFilters = {
            ...appliedFilters,
            bgv_status: status,
        };
        setFilters((previous) => ({ ...previous, bgv_status: status }));
        setAppliedFilters(nextFilters);
        setCurrentPage(1);
    };

    const selectedCompanyHeaders = () => {
        const selectedCompanyId = companyId || activeCompanyId;
        return selectedCompanyId ? { "X-Company-Id": String(selectedCompanyId) } : {};
    };

    const openOfferModal = async (candidate, mode = "send") => {
        setOfferModal({
            open: true,
            mode,
            loading: true,
            sending: false,
            approvalId: candidate.approval_id,
            data: null,
        });

        try {
            const selectedCompanyId = companyId || activeCompanyId;
            const response = await api.get(
                `/company/hiring-process/bgv/approvals/${candidate.approval_id}/offer-letter/preview`,
                {
                    params: selectedCompanyId ? { company_id: selectedCompanyId } : {},
                    headers: selectedCompanyHeaders(),
                },
            );

            setOfferModal((previous) => ({
                ...previous,
                loading: false,
                data: response.data?.data || null,
            }));
        } catch (error) {
            setOfferModal({
                open: false,
                mode: "send",
                loading: false,
                sending: false,
                approvalId: null,
                data: null,
            });
            sweetAlert.error(error.response?.data?.message || "Unable to load offer letter preview.");
        }
    };

    const handleConfirmSendOffer = async () => {
        if (!offerModal.approvalId || offerModal.sending) return;

        setOfferModal((previous) => ({ ...previous, sending: true }));
        try {
            const selectedCompanyId = companyId || activeCompanyId;
            const endpoint = offerModal.mode === "resend"
                ? `/company/hiring-process/bgv/approvals/${offerModal.approvalId}/offer-letter/resend`
                : `/company/hiring-process/bgv/approvals/${offerModal.approvalId}/offer-letter/send`;

            const response = await api.post(
                endpoint,
                selectedCompanyId ? { company_id: selectedCompanyId } : {},
                { headers: selectedCompanyHeaders() },
            );

            sweetAlert.success(response.data?.message || "Offer letter email has been queued.");
            setOfferModal({
                open: false,
                mode: "send",
                loading: false,
                sending: false,
                approvalId: null,
                data: null,
            });
            loadCandidates(currentPage);
        } catch (error) {
            setOfferModal((previous) => ({ ...previous, sending: false }));
            sweetAlert.error(error.response?.data?.message || "Unable to send offer letter.");
        }
    };

    const openOfferPdf = async (candidate, action) => {
        if (!candidate.approval_id || !candidate.candidate_offer_letter_id) return;

        const pdfWindow = action === "view" ? window.open("about:blank", "_blank") : null;
        if (pdfWindow) pdfWindow.opener = null;

        try {
            const selectedCompanyId = companyId || activeCompanyId;
            const endpoint = `/company/hiring-process/bgv/approvals/${candidate.approval_id}/offer-letter/${candidate.candidate_offer_letter_id}/${action}`;
            const response = await api.get(endpoint, {
                params: selectedCompanyId ? { company_id: selectedCompanyId } : {},
                headers: selectedCompanyHeaders(),
                responseType: "blob",
            });
            const pdfUrl = URL.createObjectURL(new Blob([response.data], { type: "application/pdf" }));

            if (action === "view") {
                if (pdfWindow) {
                    pdfWindow.location.href = pdfUrl;
                } else {
                    window.open(pdfUrl, "_blank");
                }
            } else {
                const link = document.createElement("a");
                link.href = pdfUrl;
                link.download = `Offer-Letter-${candidate.offer_letter_reference || candidate.candidate_offer_letter_id}.pdf`;
                document.body.appendChild(link);
                link.click();
                link.remove();
            }

            window.setTimeout(() => URL.revokeObjectURL(pdfUrl), 60_000);
        } catch (error) {
            pdfWindow?.close();
            sweetAlert.error(error.response?.data?.message || "Unable to open the private offer letter PDF.");
        }
    };

    const openOfferHistory = async (candidate) => {
        setOfferHistory({
            open: true,
            loading: true,
            approvalId: candidate.approval_id,
            candidateName: candidate.candidate_name || "Candidate",
            entries: [],
        });

        try {
            const selectedCompanyId = companyId || activeCompanyId;
            const response = await api.get(
                `/company/hiring-process/bgv/approvals/${candidate.approval_id}/offer-letter/history`,
                {
                    params: selectedCompanyId ? { company_id: selectedCompanyId } : {},
                    headers: selectedCompanyHeaders(),
                },
            );

            setOfferHistory((previous) => ({
                ...previous,
                loading: false,
                entries: response.data?.data || [],
            }));
        } catch (error) {
            setOfferHistory({
                open: false,
                loading: false,
                approvalId: null,
                candidateName: "",
                entries: [],
            });
            sweetAlert.error(error.response?.data?.message || "Unable to load offer letter history.");
        }
    };

    const statusCards = [
        { key: "total", label: "Total Candidates", icon: Users, tone: "total" },
        { key: "pending", label: "Pending", icon: CalendarDays, tone: "pending" },
        { key: "in_progress", label: "In Progress", icon: ShieldCheck, tone: "progress" },
        { key: "on_hold", label: "On Hold", icon: PauseCircle, tone: "hold" },
        { key: "approved", label: "Approved", icon: CheckCircle2, tone: "approved" },
        { key: "rejected", label: "Rejected", icon: XCircle, tone: "rejected" },
    ];

    return (
        <section className="bgv-page">
            <header className="bgv-page-header">
                <div className="bgv-page-title">
                    <div className="bgv-page-title-icon">
                        <ShieldCheck size={23} />
                    </div>
                    <div>
                        <h1>Background Verification</h1>
                        <p>Track candidates with issued LOIs and review their background verification status.</p>
                    </div>
                </div>
            </header>

            <div className="bgv-stats-grid" aria-label="BGV case totals">
                {statusCards.map(({ key, label, icon: Icon, tone }) => (
                    <button
                        type="button"
                        key={key}
                        className={`bgv-stat-card bgv-stat-card--${tone}`}
                        onClick={() => selectStatus(key === "total" ? "" : key)}
                        aria-pressed={key === "total" ? !appliedFilters.bgv_status : appliedFilters.bgv_status === key}
                    >
                        <span className="bgv-stat-icon"><Icon size={20} /></span>
                        <span className="bgv-stat-copy">
                            <strong>{stats[key] ?? 0}</strong>
                            <span>{label}</span>
                        </span>
                    </button>
                ))}
            </div>

            <div className="bgv-list-card">
                <form className="bgv-filters" onSubmit={applyFilters}>
                    <div className="bgv-filter-heading">
                        <span><Filter size={17} /> Filters</span>
                        <button type="button" className="bgv-reset-button" onClick={resetFilters}>
                            <RotateCcw size={14} /> Reset
                        </button>
                    </div>

                    <div className="bgv-filter-grid">
                       
                        <label>
                            <span>Department</span>
                            <select value={filters.department_id} onChange={(event) => updateFilter("department_id", event.target.value)}>
                                <option value="">All departments</option>
                                {filterOptions.departments.map((option) => (
                                    <option key={option.id} value={option.id}>{option.name}</option>
                                ))}
                            </select>
                        </label>
                        <label>
                            <span>Designation</span>
                            <select value={filters.designation_id} onChange={(event) => updateFilter("designation_id", event.target.value)}>
                                <option value="">All designations</option>
                                {filterOptions.designations.map((option) => (
                                    <option key={option.id} value={option.id}>{option.name}</option>
                                ))}
                            </select>
                        </label>
                        <label>
                            <span>Candidate</span>
                            <input
                                type="search"
                                value={filters.candidate}
                                onChange={(event) => updateFilter("candidate", event.target.value)}
                                placeholder="Name, email or mobile"
                            />
                        </label>
                        <label>
                            <span>BGV status</span>
                            <select value={filters.bgv_status} onChange={(event) => updateFilter("bgv_status", event.target.value)}>
                                <option value="">All statuses</option>
                                {BGV_STATUSES.map((status) => (
                                    <option key={status.value} value={status.value}>{status.label}</option>
                                ))}
                            </select>
                        </label>
                    </div>

                    <div className="bgv-filter-actions">
                        <button type="submit" className="bgv-apply-button">
                            <Search size={15} /> Apply filters
                        </button>
                    </div>
                </form>

                <div className="bgv-candidates-heading">
                    <div>
                        <h2>LOI candidates</h2>
                        <p>{pagination.total} candidate{pagination.total === 1 ? "" : "s"} in this view</p>
                    </div>
                </div>

                <div className="bgv-candidate-list" role="list" aria-label="LOI candidates">
                    {isLoading ? (
                        <div className="bgv-candidate-list-message" role="status">
                            <Loader2 className="bgv-spinner" size={22} /> Loading BGV cases...
                        </div>
                    ) : candidates.length === 0 ? (
                        <div className="bgv-candidate-list-message">
                            No issued LOIs match these filters.
                        </div>
                    ) : candidates.map((candidate, index) => {
                        const serialNumber = (Number(pagination.current_page || currentPage) - 1) * PAGE_SIZE + index + 1;
                        const candidateName = candidate.candidate_name || "N/A";
                        const docStatus = candidate.document_submission_status;
                        const isSubmitted = docStatus === "received" || docStatus === "submitted";
                        const countdown = !isSubmitted && docStatus !== "correction_requested"
                            ? formatCountdown(candidate.loi_expires_at, nowMs)
                            : null;
                        const isDocumentExpired = !isSubmitted
                            && docStatus !== "correction_requested"
                            && (docStatus === "expired" || candidate.loi_is_expired || Boolean(countdown?.expired));
                        const stageBadge = getCandidateStageBadge(candidate, isDocumentExpired);
                        const offerStatus = candidate.offer_letter_status;
                        const offerResponseStatus = candidate.offer_letter_response_status;
                        const sendDaysLeft = candidate.offer_send_days_left
                            ?? (candidate.days_remaining != null ? candidate.days_remaining - 6 : null);

                        return (
                            <article
                                className={`bgv-candidate-card${isDocumentExpired ? " bgv-candidate-card--expired" : ""}`}
                                key={candidate.id || `approval-${candidate.approval_id}`}
                                role="listitem"
                            >
                                <div className="bgv-candidate-card-heading">
                                    <div className="bgv-candidate-card-identity">
                                        <span className="bgv-candidate-serial">S.No. {serialNumber}</span>
                                        <div className="bgv-candidate-card-name">
                                            <h3>{candidateName}</h3>
                                            <span>
                                                {candidate.email || "N/A"}
                                                {candidate.mobile ? ` · ${candidate.mobile}` : ""}
                                            </span>
                                        </div>
                                    </div>
                                    <div className="bgv-candidate-card-actions">
                                        {offerStatus === "eligible" ? (
                                            <>
                                                <StatusBadge
                                                    status="eligible"
                                                    type="offer"
                                                    label={sendDaysLeft !== null && sendDaysLeft >= 1
                                                        ? `${sendDaysLeft} ${sendDaysLeft === 1 ? "day" : "days"} left to send`
                                                        : "Offer"}
                                                />
                                                <button
                                                    type="button"
                                                    className="bgv-offer-send-btn"
                                                    onClick={() => openOfferModal(candidate, "send")}
                                                >
                                                    <Send size={12} /> Send Offer Letter
                                                </button>
                                            </>
                                        ) : offerStatus === "sent" ? (
                                            <>
                                                <StatusBadge
                                                    status={offerResponseStatus || "sent"}
                                                    type="offer"
                                                    label={offerResponseStatus === "accepted"
                                                        ? "Offer Accepted"
                                                        : offerResponseStatus === "declined"
                                                            ? "Offer Declined"
                                                            : offerResponseStatus === "acceptance_expired"
                                                                ? "No Response — Expired"
                                                                : "Awaiting Candidate"}
                                                />
                                                <button
                                                    type="button"
                                                    className="bgv-inline-action-btn"
                                                    title={`Sent at ${formatDateTime(candidate.offer_letter_sent_at)}`}
                                                    onClick={() => openOfferPdf(candidate, "view")}
                                                >
                                                    <FileText size={12} /> View PDF
                                                </button>
                                                <button
                                                    type="button"
                                                    className="bgv-inline-action-btn"
                                                    onClick={() => openOfferPdf(candidate, "download")}
                                                >
                                                    <Download size={12} /> Download
                                                </button>
                                            </>
                                        ) : offerStatus === "failed" ? (
                                            <>
                                                <StatusBadge
                                                    status="failed"
                                                    type="offer"
                                                    label="Offer Failed"
                                                />
                                                <button
                                                    type="button"
                                                    className="bgv-offer-retry-btn"
                                                    onClick={() => openOfferModal(candidate, "retry")}
                                                >
                                                    <RefreshCw size={12} /> Retry Send
                                                </button>
                                            </>
                                        ) : offerStatus === "overdue" ? (
                                            <StatusBadge
                                                status="overdue"
                                                type="offer"
                                                label="Offer letter not sent on time"
                                            />
                                        ) : (
                                            <StatusBadge
                                                status={stageBadge.status}
                                                type={stageBadge.type}
                                                label={stageBadge.label}
                                            />
                                        )}
                                        {candidate.candidate_offer_letter_id && (
                                            <button
                                                type="button"
                                                className="bgv-inline-action-btn"
                                                onClick={() => openOfferHistory(candidate)}
                                            >
                                                <Clock size={12} /> Offer History
                                            </button>
                                        )}
                                        <button
                                            type="button"
                                            className="bgv-view-button"
                                            disabled={!candidate.id || isDocumentExpired}
                                            onClick={() => candidate.id && !isDocumentExpired && navigateTo?.(
                                                `/company/hiring-process/bgv/${candidate.id}?company_id=${encodeURIComponent(companyId || activeCompanyId)}`
                                            )}
                                            title={isDocumentExpired
                                                ? "Document link expired. Resend LOI to enable submission."
                                                : candidate.id
                                                    ? "Open BGV candidate details"
                                                    : "Available after the candidate submits the LOI documents"}
                                            aria-label={`View BGV details for ${candidateName}`}
                                        >
                                            {isDocumentExpired
                                                ? "Link expired"
                                                : candidate.id
                                                    ? <><Eye size={14} /> View</>
                                                    : "Awaiting documents"}
                                        </button>
                                    </div>
                                </div>

                                <div className="bgv-candidate-card-details">
                                    <div className="bgv-candidate-card-field">
                                        <span>Department</span>
                                        <strong>{candidate.department || "N/A"}</strong>
                                    </div>
                                    <div className="bgv-candidate-card-field">
                                        <span>Designation</span>
                                        <strong>{candidate.designation || "N/A"}</strong>
                                    </div>
                                    <div className="bgv-candidate-card-field bgv-candidate-card-field--documents">
                                        <span>Documents</span>
                                        <strong>
                                            {(() => {
                                                if (isSubmitted) {
                                                    return <StatusBadge status="received" type="document" label="Received" />;
                                                }
                                                if (docStatus === "correction_requested") {
                                                    return <StatusBadge status="correction_requested" type="document" label="Correction Requested" />;
                                                }

                                                if (isDocumentExpired) {
                                                    return <StatusBadge status="expired" type="document" label="Expired" />;
                                                }

                                                if (countdown) {
                                                    return (
                                                        <StatusBadge
                                                            status="countdown"
                                                            type="document"
                                                            label={<><Clock size={11} style={{ marginRight: 4 }} />{countdown.label}</>}
                                                        />
                                                    );
                                                }

                                                return <StatusBadge status="pending" type="document" label="Pending" />;
                                            })()}
                                        </strong>
                                    </div>
                                    <div className="bgv-candidate-card-field">
                                        <span>Joining date</span>
                                        <strong>{formatDate(candidate.joining_date)}</strong>
                                    </div>
                                    <div className="bgv-candidate-card-field">
                                        <span>Days remaining</span>
                                        <strong>{formatDaysRemaining(candidate.days_remaining)}</strong>
                                    </div>
                                </div>
                                {offerResponseStatus && (
                                    <div className={`bgv-offer-response-meta bgv-offer-response-meta--${offerResponseStatus}`} role="status">
                                        <strong>Offer response:</strong>{" "}
                                        {offerResponseStatus === "awaiting_response"
                                            ? `Awaiting candidate action; link expires ${formatDateTime(candidate.offer_letter_response_expires_at)}.`
                                            : offerResponseStatus === "acceptance_expired"
                                                ? "No response — the offer link has expired."
                                                : `${formatStatus(offerResponseStatus)}${candidate.offer_letter_responded_at ? ` on ${formatDateTime(candidate.offer_letter_responded_at)}` : ""}.`}
                                        {candidate.offer_letter_response_remarks && (
                                            <span> Remarks: {candidate.offer_letter_response_remarks}</span>
                                        )}
                                    </div>
                                )}
                            </article>
                        );
                    })}
                </div>

                <footer className="bgv-pagination">
                    <span>
                        Page <strong>{pagination.current_page}</strong> of <strong>{pagination.last_page}</strong>
                    </span>
                    <div>
                        <button
                            type="button"
                            onClick={() => setCurrentPage((page) => Math.max(1, page - 1))}
                            disabled={isLoading || pagination.current_page <= 1}
                            aria-label="Previous page"
                        >
                            <ChevronLeft size={17} />
                        </button>
                        <button
                            type="button"
                            onClick={() => setCurrentPage((page) => Math.min(pagination.last_page, page + 1))}
                            disabled={isLoading || pagination.current_page >= pagination.last_page}
                            aria-label="Next page"
                        >
                            <ChevronRight size={17} />
                        </button>
                    </div>
                </footer>
            </div>

            {offerModal.open && (
                <div className="bgv-offer-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="bgv-offer-modal-title">
                    <div className="bgv-offer-modal">
                        <header className="bgv-offer-modal-header">
                            <div>
                                <h2 id="bgv-offer-modal-title">
                                    {offerModal.mode === "view"
                                        ? "Offer Letter Preview"
                                        : offerModal.mode === "resend"
                                            ? "Confirm Resend Offer Letter"
                                            : offerModal.mode === "retry"
                                                ? "Retry Offer Letter Delivery"
                                                : "Confirm Send Offer Letter"}
                                </h2>
                                <p>Review approved offer details before sending.</p>
                            </div>
                            <button
                                type="button"
                                className="bgv-offer-modal-close"
                                aria-label="Close modal"
                                onClick={() => setOfferModal({ open: false, mode: "send", loading: false, sending: false, approvalId: null, data: null })}
                            >
                                <X size={18} />
                            </button>
                        </header>

                        <div className="bgv-offer-modal-body">
                            {offerModal.loading ? (
                                <div className="bgv-candidate-list-message" role="status">
                                    <Loader2 className="bgv-spinner" size={22} /> Loading offer letter preview...
                                </div>
                            ) : offerModal.data ? (
                                <>
                                    <div className="bgv-offer-summary-grid">
                                        <div>
                                            <span>Candidate Name</span>
                                            <strong>{offerModal.data.candidate_name || "N/A"}</strong>
                                        </div>
                                        <div>
                                            <span>Designation</span>
                                            <strong>{offerModal.data.designation || "N/A"}</strong>
                                        </div>
                                        <div>
                                            <span>{offerModal.data.offer_type === "intern" ? "Approved Stipend" : "Approved CTC / Salary"}</span>
                                            <strong>{offerModal.data.offer_type === "intern"
                                                ? `${formatCurrency(offerModal.data.stipend_amount, offerModal.data.currency)} per ${offerModal.data.stipend_period || "period"}`
                                                : formatCurrency(offerModal.data.approved_salary, offerModal.data.currency)}</strong>
                                        </div>
                                        <div>
                                            <span>Joining Date</span>
                                            <strong>
                                                {formatDate(offerModal.data.joining_date)} ({formatDaysRemaining(offerModal.data.days_remaining)})
                                            </strong>
                                        </div>
                                        <div>
                                            <span>Company &amp; Branch</span>
                                            <strong>
                                                {offerModal.data.company || "N/A"}
                                                {offerModal.data.branch ? ` — ${offerModal.data.branch}` : ""}
                                            </strong>
                                        </div>
                                        <div>
                                            <span>Offer Reference</span>
                                            <strong>{offerModal.data.offer_letter_reference || "N/A"}</strong>
                                        </div>
                                        {offerModal.data.offer_type === "intern" && (
                                            <div>
                                                <span>Internship Duration</span>
                                                <strong>{offerModal.data.internship_duration || "N/A"}</strong>
                                            </div>
                                        )}
                                    </div>

                                    {offerModal.data.offer_letter_error && (
                                        <div className="bgv-offer-error-banner" role="alert">
                                            Previous delivery error: {offerModal.data.offer_letter_error}
                                        </div>
                                    )}

                                </>
                            ) : null}
                        </div>

                        <footer className="bgv-offer-modal-footer">
                            <button
                                type="button"
                                className="bgv-reset-button"
                                onClick={() => setOfferModal({ open: false, mode: "send", loading: false, sending: false, approvalId: null, data: null })}
                            >
                                Close
                            </button>
                            {offerModal.mode !== "view" && offerModal.data && (
                                <button
                                    type="button"
                                    className="bgv-offer-send-btn"
                                    disabled={offerModal.sending}
                                    onClick={handleConfirmSendOffer}
                                >
                                    {offerModal.sending
                                        ? <><Loader2 size={14} className="bgv-spinner" /> Sending...</>
                                        : offerModal.mode === "resend"
                                            ? <><RefreshCw size={14} /> Confirm Resend Offer Letter</>
                                            : offerModal.mode === "retry"
                                                ? <><RefreshCw size={14} /> Retry Send Offer Letter</>
                                                : <><Send size={14} /> Confirm &amp; Send Offer Letter</>}
                                </button>
                            )}
                        </footer>
                    </div>
                </div>
            )}

            {offerHistory.open && (
                <div className="bgv-offer-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="bgv-offer-history-title">
                    <div className="bgv-offer-modal bgv-offer-history-modal">
                        <header className="bgv-offer-modal-header">
                            <div>
                                <h2 id="bgv-offer-history-title">Offer Letter History</h2>
                                <p>{offerHistory.candidateName}</p>
                            </div>
                            <button
                                type="button"
                                className="bgv-offer-modal-close"
                                aria-label="Close offer history"
                                onClick={() => setOfferHistory((previous) => ({ ...previous, open: false }))}
                            >
                                <X size={18} />
                            </button>
                        </header>
                        <div className="bgv-offer-modal-body">
                            {offerHistory.loading ? (
                                <div className="bgv-candidate-list-message" role="status">
                                    <Loader2 className="bgv-spinner" size={22} /> Loading offer history...
                                </div>
                            ) : offerHistory.entries.length === 0 ? (
                                <div className="bgv-candidate-list-message">No offer letters have been generated.</div>
                            ) : (
                                <div className="bgv-offer-history-list">
                                    {offerHistory.entries.map((entry) => (
                                        <article className="bgv-offer-history-entry" key={entry.id}>
                                            <div className="bgv-offer-history-heading">
                                                <div>
                                                    <strong>{entry.offer_type === "intern"
                                                        ? "Internship Offer"
                                                        : `${entry.offer_type === "fresher" ? "Trainee" : entry.offer_type} Offer`}</strong>
                                                    <span>{entry.reference} · Template version {entry.template_version}</span>
                                                </div>
                                                <StatusBadge
                                                    status={entry.status}
                                                    type="offer"
                                                    label={formatStatus(entry.status)}
                                                />
                                            </div>
                                            <div className="bgv-offer-history-details">
                                                <span>Generated: {formatDateTime(entry.generated_at)}</span>
                                                <span>Sent: {formatDateTime(entry.sent_at)}</span>
                                                <span>Email: {formatStatus(entry.email_status)}</span>
                                                <span>Joining: {formatDate(entry.joining_date)}</span>
                                                {entry.response_expires_at && (
                                                    <span>Response deadline: {formatDateTime(entry.response_expires_at)}</span>
                                                )}
                                                {entry.responded_at && (
                                                    <span>Responded: {formatDateTime(entry.responded_at)}</span>
                                                )}
                                            </div>
                                            {entry.response_remarks && (
                                                <p className="bgv-offer-history-remarks">Candidate remarks: {entry.response_remarks}</p>
                                            )}
                                            {entry.has_pdf && (
                                                <div className="bgv-offer-history-actions">
                                                    <button
                                                        type="button"
                                                        className="bgv-inline-action-btn"
                                                        onClick={() => openOfferPdf({
                                                            approval_id: offerHistory.approvalId,
                                                            candidate_offer_letter_id: entry.id,
                                                            offer_letter_reference: entry.reference,
                                                        }, "view")}
                                                    >
                                                        <FileText size={12} /> View PDF
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="bgv-inline-action-btn"
                                                        onClick={() => openOfferPdf({
                                                            approval_id: offerHistory.approvalId,
                                                            candidate_offer_letter_id: entry.id,
                                                            offer_letter_reference: entry.reference,
                                                        }, "download")}
                                                    >
                                                        <Download size={12} /> Download PDF
                                                    </button>
                                                </div>
                                            )}
                                        </article>
                                    ))}
                                </div>
                            )}
                        </div>
                        <footer className="bgv-offer-modal-footer">
                            <button
                                type="button"
                                className="bgv-reset-button"
                                onClick={() => setOfferHistory((previous) => ({ ...previous, open: false }))}
                            >
                                Close
                            </button>
                        </footer>
                    </div>
                </div>
            )}
        </section>
    );
}

export default BgvCandidates;
