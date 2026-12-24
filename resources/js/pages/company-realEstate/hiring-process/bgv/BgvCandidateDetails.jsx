import React, { useCallback, useEffect, useState } from "react";
import {
    ArrowLeft,
    Check,
    CheckCircle2,
    Download,
    Eye,
    FileText,
    History,
    Loader2,
    Lock,
    Mail,
    MessageSquare,
    RefreshCw,
    Save,
    Send,
    ShieldCheck,
    UserRound,
    X,
    XCircle,
} from "lucide-react";

import api from "../../../../services/api";
import sweetAlert from "../../../../utils/sweetAlert";
import "./BgvCandidateDetails.css";

const getRouteCompanyId = () => new URLSearchParams(window.location.search).get("company_id");

const BGV_STATUSES = [
    { value: "on_hold", label: "On Hold" },
    { value: "approved", label: "Approved" },
    { value: "rejected", label: "Rejected" },
];

const DOCUMENT_REVIEW_STATUSES = [
    { value: "verified", label: "Verified" },
    { value: "rejected", label: "Not Verified" },
];

const getErrorMessage = (error, fallback) => {
    const errors = error.response?.data?.errors;
    if (errors) return Object.values(errors).flat().join(" ");
    return error.response?.data?.message || fallback;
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

const formatDate = (dateString, includeTime = false) => {
    if (!dateString) return "N/A";

    const date = new Date(
        includeTime || String(dateString).includes("T")
            ? dateString
            : `${dateString}T00:00:00`
    );
    if (Number.isNaN(date.getTime())) return "N/A";

    return date.toLocaleString("en-IN", {
        year: "numeric",
        month: "short",
        day: "numeric",
        ...(includeTime ? { hour: "2-digit", minute: "2-digit" } : {}),
    });
};

const formatValue = (value) => {
    if (value === null || value === undefined || value === "") return "N/A";
    return String(value);
};

const formatStatus = (value) => {
    if (!value) return "Not recorded";

    return value
        .split("_")
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(" ");
};

const isBankStatementDocument = (document) =>
    document.document_type.startsWith("bank_statement");

const requiresCarefulReview = (document) =>
    isBankStatementDocument(document)
    || ["identity_verification", "pan_card"].includes(document.document_type);

const getCarefulReviewPrompt = (document) => {
    if (isBankStatementDocument(document)) {
        return "Have you carefully reviewed this bank statement and its three-month coverage?";
    }

    if (document.document_type === "identity_verification") {
        return "Have you carefully reviewed this Aadhaar document and its details?";
    }

    return "Have you carefully reviewed this PAN document and its details?";
};

const getDocumentLabel = (document) => {
    if (document.document_type === "identity_verification") return "Aadhaar document";
    if (document.document_type === "pan_card") return "PAN card";
    if (document.document_type === "previous_employer_offer_letter") return "Previous employer offer letter";
    if (document.document_type === "additional_document") return "Additional supporting document";
    if (document.document_type === "bank_statement_combined") return "Bank statement document";
    if (document.document_type === "bank_statement_monthly") {
        return `Bank statement - ${formatDate(document.statement_month)}`;
    }

    return formatStatus(document.document_type);
};

const isPreviewable = (mimeType = "") =>
    mimeType === "application/pdf" || mimeType.startsWith("image/");

const statusClassName = (status) => (status || "unknown").replace(/[^a-z0-9_-]/gi, "").toLowerCase();

function DetailField({ label, value, children }) {
    return (
        <div className="bgv-detail-field">
            <span>{label}</span>
            <strong>{children || formatValue(value)}</strong>
        </div>
    );
}

function StatusBadge({ status }) {
    return (
        <span className={`bgv-detail-status bgv-detail-status--${statusClassName(status)}`}>
            {formatStatus(status)}
        </span>
    );
}

function DocumentVerificationBadge({ document }) {
    const verificationStatus = document?.verification_status;
    const isVerified = verificationStatus === "verified";
    const isPending = verificationStatus === "pending";
    const status = !document
        ? "unknown"
        : isVerified
            ? "verified"
            : isPending
                ? "pending"
                : "not_verified";
    const label = !document
        ? "N/A"
        : isVerified
            ? "Verified"
            : isPending
                ? "Pending"
                : "Not Verified";

    return (
        <span className={`bgv-detail-status bgv-detail-status--${status}`}>
            {document && !isPending && (isVerified
                ? <CheckCircle2 size={12} />
                : <XCircle size={12} />)}
            {label}
        </span>
    );
}

function BgvCandidateDetails({ navigateTo, caseId, company }) {
    const activeCompanyId = getRouteCompanyId() || company?.id || getStoredCompany()?.id || "";
    const [details, setDetails] = useState(null);
    const [isLoading, setIsLoading] = useState(true);
    const [preview, setPreview] = useState(null);
    const [documentActionId, setDocumentActionId] = useState(null);
    const [selectedDocument, setSelectedDocument] = useState(null);
    const [documentReviewForm, setDocumentReviewForm] = useState({
        status: "",
        remarks: "",
        carefully_reviewed: false,
    });
    const [documentReviewError, setDocumentReviewError] = useState("");
    const [isSavingDocumentReview, setIsSavingDocumentReview] = useState(false);
    const [isStatusModalOpen, setIsStatusModalOpen] = useState(false);
    const [statusForm, setStatusForm] = useState({
        status: "",
        remarks: "",
        documents_checked: false,
    });
    const [statusError, setStatusError] = useState("");
    const [isSavingStatus, setIsSavingStatus] = useState(false);
    const [isPermissionModalOpen, setIsPermissionModalOpen] = useState(false);
    const [permissionForm, setPermissionForm] = useState({
        remarks: "",
    });
    const [permissionError, setPermissionError] = useState("");
    const [isSendingPermission, setIsSendingPermission] = useState(false);
    const [isDocumentRequestOpen, setIsDocumentRequestOpen] = useState(false);
    const [documentRequestForm, setDocumentRequestForm] = useState({
        remarks: "",
        requested_documents: "",
    });
    const [documentRequestError, setDocumentRequestError] = useState("");
    const [isSavingDocumentRequest, setIsSavingDocumentRequest] = useState(false);
    const [isSendingOffer, setIsSendingOffer] = useState(false);
    const [offerHistory, setOfferHistory] = useState({
        open: false,
        loading: false,
        entries: [],
    });

    const getCompanyHeaders = useCallback(() => (
        activeCompanyId ? { "X-Company-Id": String(activeCompanyId) } : {}
    ), [activeCompanyId]);

    const loadDetails = useCallback(async () => {
        setIsLoading(true);
        try {
            const response = await api.get(`/company/hiring-process/bgv/${caseId}`, {
                headers: getCompanyHeaders(),
                params: activeCompanyId ? { company_id: activeCompanyId } : {},
            });

            if (!response.data?.success || !response.data?.data) {
                throw new Error(response.data?.message || "BGV case details were not found.");
            }

            setDetails(response.data.data);
        } catch (error) {
            console.error("Unable to load BGV candidate details:", error);
            sweetAlert.error(error.response?.data?.message || "Unable to load BGV candidate details.");
        } finally {
            setIsLoading(false);
        }
    }, [activeCompanyId, caseId, getCompanyHeaders]);

    const openOfferPdf = async (offerLetterId, action, reference) => {
        if (!details?.loi?.approval_id) return;

        try {
            const endpoint = `/company/hiring-process/bgv/approvals/${details.loi.approval_id}/offer-letter/${offerLetterId}/${action}`;
            const response = await api.get(endpoint, {
                headers: getCompanyHeaders(),
                params: activeCompanyId ? { company_id: activeCompanyId } : {},
                responseType: "blob",
            });
            const url = URL.createObjectURL(new Blob([response.data], { type: "application/pdf" }));

            if (action === "view") {
                setPreview({
                    url,
                    mime_type: "application/pdf",
                    name: `Offer Letter ${reference || offerLetterId}`,
                });
                return;
            }

            const anchor = window.document.createElement("a");
            anchor.href = url;
            anchor.download = `Offer-Letter-${reference || offerLetterId}.pdf`;
            window.document.body.appendChild(anchor);
            anchor.click();
            anchor.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 30000);
        } catch (error) {
            console.error("Unable to access the private offer letter PDF:", error);
            sweetAlert.error(error.response?.data?.message || "Unable to access the offer letter PDF.");
        }
    };

    const openOfferHistory = async () => {
        if (!details?.loi?.approval_id) return;
        if (offerHistory.open) {
            setOfferHistory((previous) => ({ ...previous, open: false }));
            return;
        }

        setOfferHistory({ open: true, loading: true, entries: [] });
        try {
            const response = await api.get(
                `/company/hiring-process/bgv/approvals/${details.loi.approval_id}/offer-letter/history`,
                {
                    headers: getCompanyHeaders(),
                    params: activeCompanyId ? { company_id: activeCompanyId } : {},
                },
            );
            setOfferHistory({ open: true, loading: false, entries: response.data?.data || [] });
        } catch (error) {
            setOfferHistory({ open: false, loading: false, entries: [] });
            sweetAlert.error(error.response?.data?.message || "Unable to load offer letter history.");
        }
    };

    const handleOfferSend = async () => {
        if (!details?.loi?.approval_id || isSendingOffer) return;

        const isResend = loi.offer_letter_status === "sent";
        const confirmation = await sweetAlert.confirm(
            isResend
                ? "This will issue a new offer letter version and invalidate the previous pending response link."
                : "Generate the approved offer letter PDF and email it to the candidate?",
            {
                title: isResend ? "Resend offer letter?" : "Send offer letter?",
                confirmText: isResend ? "Resend offer" : "Send offer",
            },
        );
        if (!confirmation.isConfirmed) return;

        setIsSendingOffer(true);
        try {
            const endpoint = `/company/hiring-process/bgv/approvals/${details.loi.approval_id}/offer-letter/${isResend ? "resend" : "send"}`;
            const response = await api.post(
                endpoint,
                activeCompanyId ? { company_id: activeCompanyId } : {},
                {
                    headers: getCompanyHeaders(),
                    params: activeCompanyId ? { company_id: activeCompanyId } : {},
                },
            );
            await loadDetails();
            sweetAlert.success(response.data?.message || "Offer letter email has been queued.");
        } catch (error) {
            sweetAlert.error(getErrorMessage(error, "Unable to send offer letter."));
        } finally {
            setIsSendingOffer(false);
        }
    };

    const openStatusModal = () => {
        setStatusForm({
            status: "",
            remarks: "",
            documents_checked: false,
        });
        setStatusError("");
        setIsStatusModalOpen(true);
    };

    const openPermissionModal = () => {
        setPermissionForm({ remarks: "" });
        setPermissionError("");
        setIsPermissionModalOpen(true);
    };

    const submitSeniorHrPermission = async (event) => {
        event.preventDefault();
        if (!details || isSendingPermission) return;

        setIsSendingPermission(true);
        setPermissionError("");
        try {
            const response = await api.post(
                `/company/hiring-process/bgv/${caseId}/senior-hr-permission`,
                permissionForm,
                {
                    headers: getCompanyHeaders(),
                    params: activeCompanyId ? { company_id: activeCompanyId } : {},
                }
            );
            setIsPermissionModalOpen(false);
            await loadDetails();
            sweetAlert.success(response.data?.message || "Permission request email sent to Senior HR.");
        } catch (error) {
            console.error("Unable to send Senior HR permission request:", error);
            setPermissionError(getErrorMessage(error, "Unable to send Senior HR permission request."));
        } finally {
            setIsSendingPermission(false);
        }
    };

    const submitCaseStatus = async (event) => {
        event.preventDefault();
        if (!details || isSavingStatus) return;

        setIsSavingStatus(true);
        setStatusError("");
        try {
            const response = await api.patch(
                `/company/hiring-process/bgv/${caseId}/status`,
                { ...statusForm, verification_category: "overall_status" },
                {
                    headers: getCompanyHeaders(),
                    params: activeCompanyId ? { company_id: activeCompanyId } : {},
                }
            );
            setIsStatusModalOpen(false);
            await loadDetails();
            sweetAlert.success(response.data?.message || "BGV status updated.");
        } catch (error) {
            console.error("Unable to update BGV status:", error);
            setStatusError(getErrorMessage(error, "Unable to update BGV status."));
        } finally {
            setIsSavingStatus(false);
        }
    };

    const submitDocumentRequest = async (event) => {
        event.preventDefault();
        if (!details || isSavingDocumentRequest) return;

        setIsSavingDocumentRequest(true);
        setDocumentRequestError("");
        try {
            const requestedDocuments = documentRequestForm.requested_documents
                .split(/\r?\n/)
                .map((document) => document.trim())
                .filter(Boolean);
            const response = await api.post(
                `/company/hiring-process/bgv/${caseId}/document-requests`,
                {
                    remarks: documentRequestForm.remarks,
                    requested_documents: requestedDocuments,
                },
                {
                    headers: getCompanyHeaders(),
                    params: activeCompanyId ? { company_id: activeCompanyId } : {},
                }
            );
            setIsDocumentRequestOpen(false);
            setDocumentRequestForm({ remarks: "", requested_documents: "" });
            await loadDetails();
            sweetAlert.success(response.data?.message || "Secure document request sent to the candidate.");
        } catch (error) {
            console.error("Unable to request candidate documents:", error);
            setDocumentRequestError(getErrorMessage(error, "Unable to request candidate documents."));
        } finally {
            setIsSavingDocumentRequest(false);
        }
    };

    useEffect(() => {
        if (caseId) {
            loadDetails();
        }
    }, [caseId, loadDetails]);

    useEffect(() => () => {
        if (preview?.url) {
            URL.revokeObjectURL(preview.url);
        }
    }, [preview]);

    const getCandidateDocumentUrl = (documentId) =>
        `/company/hiring-process/applications/${details.application.id}/loi-submissions/${details.loi.submission_id}/documents/${documentId}/download`;

    const handleDocumentAction = async (document, action) => {
        if (!details || documentActionId) return;

        setDocumentActionId(document.id);
        try {
            const response = await api.get(getCandidateDocumentUrl(document.id), {
                headers: getCompanyHeaders(),
                responseType: "blob",
            });
            const url = URL.createObjectURL(response.data);

            if (action === "view") {
                if (!isPreviewable(response.data.type || document.mime_type)) {
                    URL.revokeObjectURL(url);
                    sweetAlert.info("Preview is not available for this file type. Use Download instead.");
                    return;
                }

                setPreview({
                    url,
                    mime_type: response.data.type || document.mime_type,
                    name: getDocumentLabel(document),
                });
                return;
            }

            const anchor = window.document.createElement("a");
            anchor.href = url;
            anchor.download = `${getDocumentLabel(document).replace(/[^a-z0-9-_ ]/gi, "").replace(/\s+/g, "-")}-${document.id}`;
            window.document.body.appendChild(anchor);
            anchor.click();
            anchor.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 30000);
        } catch (error) {
            console.error("Unable to access candidate document:", error);
            sweetAlert.error(error.response?.status === 404
                ? "This candidate document is no longer available."
                : "Unable to access the candidate document.");
        } finally {
            setDocumentActionId(null);
        }
    };

    const openDocumentReview = (document) => {
        setSelectedDocument(document);
        setDocumentReviewForm({ status: "", remarks: "", carefully_reviewed: false });
        setDocumentReviewError("");
    };

    const renderDocumentActions = (document) => (
        <div className="bgv-document-actions">
            <button
                type="button"
                onClick={() => handleDocumentAction(document, "view")}
                disabled={documentActionId === document.id || !isPreviewable(document.mime_type)}
                title={isPreviewable(document.mime_type) ? "View document" : "Preview is not supported for this file type"}
            >
                {documentActionId === document.id
                    ? <Loader2 className="bgv-detail-spinner" size={14} />
                    : <Eye size={14} />}
                View
            </button>
            <button
                type="button"
                onClick={() => handleDocumentAction(document, "download")}
                disabled={documentActionId === document.id}
            >
                <Download size={14} /> Download
            </button>
            {document.verification_status === "pending"
                && (
                    document.document_type !== "identity_verification"
                    || document.id === aadhaarDocument?.id
                ) && (
                    <button
                        type="button"
                        onClick={() => openDocumentReview(document)}
                        disabled={isSavingDocumentReview || documentActionId === document.id}
                        title="Review document and record remarks"
                    >
                        <MessageSquare size={14} /> Review / Remarks
                    </button>
                )}
        </div>
    );

    const submitDocumentReview = async (event) => {
        event.preventDefault();
        if (!details || !selectedDocument || isSavingDocumentReview) return;

        setIsSavingDocumentReview(true);
        setDocumentReviewError("");
        try {
            const endpoint = selectedDocument.document_type === "identity_verification"
                ? `/company/hiring-process/applications/${details.application.id}/loi-submissions/${details.loi.submission_id}/identity-verification`
                : `/company/hiring-process/bgv/${caseId}/documents/${selectedDocument.id}/verification`;
            const reviewData = {
                status: documentReviewForm.status,
                remarks: documentReviewForm.remarks,
                ...(requiresCarefulReview(selectedDocument)
                    ? { carefully_reviewed: documentReviewForm.carefully_reviewed }
                    : {}),
            };
            const response = await api.patch(endpoint, reviewData, {
                headers: getCompanyHeaders(),
                params: activeCompanyId ? { company_id: activeCompanyId } : {},
            });

            setSelectedDocument(null);
            await loadDetails();
            sweetAlert.success(response.data?.message || "Document review saved.");
        } catch (error) {
            console.error("Unable to save BGV document review:", error);
            setDocumentReviewError(getErrorMessage(error, "Unable to save document review."));
        } finally {
            setIsSavingDocumentReview(false);
        }
    };

    const closePreview = () => setPreview(null);

    if (isLoading) {
        return (
            <div className="bgv-detail-loading">
                <Loader2 className="bgv-detail-spinner" size={25} />
                <span>Loading candidate details...</span>
            </div>
        );
    }

    if (!details) {
        return (
            <div className="bgv-detail-empty">
                <ShieldCheck size={30} />
                <h1>BGV case not available</h1>
                <p>The case may have moved or you may not have access to its branch.</p>
                <button type="button" onClick={() => navigateTo?.(`/company/hiring-process/bgv?company_id=${activeCompanyId}`)}>
                    <ArrowLeft size={16} /> Back to BGV
                </button>
            </div>
        );
    }

    const {
        application,
        case: bgvCase,
        candidate_documents: candidateDocuments,
        loi,
        permissions,
        reviewer_name: reviewerName,
        status_history: statusHistory,
    } = details;
    const aadhaarDocument = candidateDocuments.find((document) => document.document_type === "identity_verification") || null;
    const panDocument = candidateDocuments.find((document) => document.document_type === "pan_card") || null;
    const bankStatementDocument = candidateDocuments.find(
        (document) => document.document_type === "bank_statement_combined"
    ) || null;
    const hasBankStatementDocuments = candidateDocuments.some(isBankStatementDocument);
    const areAllDocumentsReviewed =
        candidateDocuments.length > 0
        && candidateDocuments.every(
            (document) =>
                ["verified", "rejected"].includes(document.verification_status)
                && Boolean(String(document.remarks ?? "").trim())
        );
    const caseStatusCannotSubmit =
        !statusForm.status
        || statusForm.status === bgvCase.status
        || !statusForm.remarks.trim()
        || !statusForm.documents_checked;
    const documentGroups = [
        {
            title: "Previous employer offer letter",
            documents: candidateDocuments.filter((document) =>
                document.document_type === "previous_employer_offer_letter"
            ),
        },
        {
            title: "Additional supporting documents",
            documents: candidateDocuments.filter((document) => document.document_type === "additional_document"),
        },
    ].filter((group) => group.documents.length > 0);
    const supportingDocuments = documentGroups.flatMap((group) => group.documents);
    const hasSupportingDocuments = supportingDocuments.length > 0;
    const supportingSummaryDocument = supportingDocuments.length === 0
        ? null
        : supportingDocuments.every((doc) => doc.verification_status === "verified")
            ? { verification_status: "verified" }
            : supportingDocuments.some((doc) => doc.verification_status === "rejected" || doc.verification_status === "not_verified")
                ? { verification_status: "rejected" }
                : { verification_status: "pending" };
    const verifiedDocumentsCount = candidateDocuments.filter(
        (document) => document.verification_status === "verified"
    ).length;
    const hasRejectedDocument = candidateDocuments.some(
        (document) => document.verification_status === "rejected" || document.verification_status === "not_verified"
    );
    const loiSent = Boolean(loi.sent_at || loi.submission_id || bgvCase.id);
    const docsSubmitted = candidateDocuments.length > 0
        && loi.document_submission_status !== "correction_requested";
    const offerStatus = loi.offer_letter_status;
    const offerResponseStatus = loi.offer_letter_response_status;
    const isInternOffer = loi.offer_letter_type === "intern"
        || String(loi.employment_type || "").toLowerCase().includes("intern");
    const isTraineeOffer = loi.offer_letter_type === "trainee"
        || String(loi.employment_type || "").toLowerCase().includes("trainee");
    const candidateOfferType = isInternOffer
        ? "intern"
        : isTraineeOffer || loi.offer_letter_type === "fresher"
            ? "trainee"
            : loi.offer_letter_type
                || (loi.experience_years === null || loi.experience_years === undefined
                    ? null
                    : Number(loi.experience_years) > 0
                        ? "experienced"
                        : "fresher");
    const offerCompensation = isInternOffer
        ? loi.stipend_amount
            ? `₹${Number(loi.stipend_amount).toLocaleString("en-IN")} per ${loi.stipend_period || "period"}`
            : "N/A"
        : loi.approved_ctc
            ? `₹${Number(loi.approved_ctc).toLocaleString("en-IN")} INR`
            : "N/A";

    const bgvPipelineStages = [
        {
            key: "loi",
            label: "LOI Sent",
            status: loi.sent_at ? formatDate(loi.sent_at, true) : "LOI Sent",
            state: loiSent ? "completed" : "active",
            icon: loiSent ? <Check size={16} /> : "1",
        },
        {
            key: "documents",
            label: "Documents",
            status: docsSubmitted
                ? (loi.submitted_at ? `Received · ${formatDate(loi.submitted_at, true)}` : "Documents Received")
                : loi.document_submission_status === "correction_requested"
                    ? "Correction Requested"
                    : "Awaiting Documents",
            state: docsSubmitted ? "completed" : loiSent ? "active" : "locked",
            icon: docsSubmitted ? <Check size={16} /> : loiSent ? "2" : <Lock size={14} />,
        },
        {
            key: "verification",
            label: "Verification",
            status: hasRejectedDocument
                ? "Not Verified / Review"
                : candidateDocuments.length > 0 && areAllDocumentsReviewed
                    ? `All Verified (${verifiedDocumentsCount}/${candidateDocuments.length})`
                    : candidateDocuments.length > 0
                        ? `${verifiedDocumentsCount}/${candidateDocuments.length} Verified`
                        : "Pending Documents",
            state: hasRejectedDocument
                ? "rejected"
                : candidateDocuments.length > 0 && areAllDocumentsReviewed
                    ? "completed"
                    : candidateDocuments.length > 0
                        ? "active"
                        : "locked",
            icon: hasRejectedDocument
                ? <XCircle size={16} />
                : candidateDocuments.length > 0 && areAllDocumentsReviewed
                    ? <Check size={16} />
                    : candidateDocuments.length > 0
                        ? "3"
                        : <Lock size={14} />,
        },
        {
            key: "decision",
            label: "BGV Decision",
            status: `Status: ${formatStatus(bgvCase.status)}`,
            state: bgvCase.status === "approved"
                ? "completed"
                : bgvCase.status === "rejected"
                    ? "rejected"
                    : ["in_progress", "on_hold"].includes(bgvCase.status)
                        ? "active"
                        : "locked",
            icon: bgvCase.status === "approved"
                ? <ShieldCheck size={16} />
                : bgvCase.status === "rejected"
                    ? <XCircle size={16} />
                    : ["in_progress", "on_hold"].includes(bgvCase.status)
                        ? "4"
                        : <Lock size={14} />,
        },
        {
            key: "offer",
            label: "Offer Letter",
            status: offerStatus === "sent"
                ? "Offer Sent"
                : offerStatus === "overdue"
                    ? "Not Sent on Time"
                    : offerStatus === "failed"
                        ? "Delivery Failed"
                        : offerStatus === "eligible"
                            ? "Eligible to Send"
                            : offerStatus === "queued"
                                ? "Sending..."
                                : "Not Eligible",
            state: offerStatus === "sent"
                ? "completed"
                : offerStatus === "overdue" || offerStatus === "failed"
                    ? "rejected"
                    : offerStatus === "eligible" || offerStatus === "queued"
                        ? "active"
                        : "locked",
            icon: offerStatus === "sent"
                ? <Check size={16} />
                : offerStatus === "overdue" || offerStatus === "failed"
                    ? <XCircle size={16} />
                    : offerStatus === "eligible" || offerStatus === "queued"
                        ? <FileText size={14} />
                        : <Lock size={14} />,
        },
    ];

    const backToBgv = () => navigateTo?.(`/company/hiring-process/bgv?company_id=${activeCompanyId}`);

    return (
        <main className="bgv-detail-page">
            <header className="bgv-detail-header">
                <button type="button" className="bgv-detail-back" onClick={backToBgv}>
                    <ArrowLeft size={17} /> Back to BGV
                </button>
                <div className="bgv-detail-title-row">
                    <div className="bgv-detail-title">
                        <div className="bgv-detail-title-icon"><ShieldCheck size={22} /></div>
                        <div>
                            <h1>{application.full_name}</h1>
                            <p>{formatValue(application.email)} · {formatValue(application.phone)}</p>
                        </div>
                    </div>
                    <div className="bgv-detail-header-actions">
                        <StatusBadge status={bgvCase.status} />
                        {permissions.can_update_status && bgvCase.status === "on_hold" && (
                            <button
                                type="button"
                                className="bgv-secondary-action"
                                onClick={() => {
                                    setDocumentRequestForm({ remarks: "", requested_documents: "" });
                                    setDocumentRequestError("");
                                    setIsDocumentRequestOpen(true);
                                }}
                            >
                                <FileText size={15} /> Request documents
                            </button>
                        )}
                        {permissions.can_request_senior_hr_permission && areAllDocumentsReviewed && (
                            <button type="button" className="bgv-secondary-action" onClick={openPermissionModal}>
                                <Mail size={15} /> Senior HR Permission
                            </button>
                        )}
                        {permissions.can_update_status && areAllDocumentsReviewed && (
                            <button type="button" className="bgv-primary-action" onClick={openStatusModal}>
                                <ShieldCheck size={15} /> Update Status
                            </button>
                        )}
                    </div>
                </div>
            </header>

            <div className="bgv-stepper-container">
                <div className="bgv-stepper-title">
                    <ShieldCheck size={16} />
                    <span>BGV &amp; Onboarding Progression Pipeline</span>
                </div>
                <div className="bgv-stepper-steps-wrapper">
                    {bgvPipelineStages.map((stage) => (
                        <div className="bgv-stepper-step" key={stage.key}>
                            <div className={`bgv-step-circle ${stage.state}`}>
                                {stage.icon}
                            </div>
                            <div className="bgv-step-details">
                                <span className="bgv-step-label">{stage.label}</span>
                                <span className="bgv-step-status">{stage.status}</span>
                            </div>
                        </div>
                    ))}
                </div>
            </div>

            <section className="bgv-detail-card bgv-offer-detail-card">
                <div className="bgv-detail-section-heading">
                    <FileText size={18} />
                    <div>
                        <h2>Offer Letter</h2>
                        <p>Approved terms, candidate response, and generated offer documents.</p>
                    </div>
                    <StatusBadge status={offerResponseStatus || offerStatus} />
                </div>
                <div className="bgv-offer-detail-grid">
                    <DetailField label="Offer type" value={formatStatus(candidateOfferType)} />
                    <DetailField label="Offer reference" value={loi.offer_letter_reference} />
                    <DetailField label="Template version" value={loi.offer_letter_template_version ? `Version ${loi.offer_letter_template_version}` : null} />
                    <DetailField label={isInternOffer ? "Approved stipend" : "Approved annual CTC"} value={offerCompensation} />
                    <DetailField label="Joining date" value={formatDate(loi.approved_joining_date || loi.joining_date)} />
                    <DetailField label="Email status" value={formatStatus(loi.offer_letter_email_status)} />
                    <DetailField label="Sent at" value={formatDate(loi.offer_letter_sent_at, true)} />
                    <DetailField label="Candidate response" value={formatStatus(offerResponseStatus)} />
                    {offerResponseStatus === "awaiting_response" && (
                        <DetailField label="Response deadline" value={formatDate(loi.offer_letter_response_expires_at, true)} />
                    )}
                    {offerResponseStatus === "accepted" || offerResponseStatus === "declined" ? (
                        <DetailField label="Responded at" value={formatDate(loi.offer_letter_responded_at, true)} />
                    ) : null}
                </div>
                {offerResponseStatus === "awaiting_response" && (
                    <div className="bgv-offer-detail-notice bgv-offer-detail-notice--pending" role="status">
                        Awaiting candidate action. The response link expires {formatDate(loi.offer_letter_response_expires_at, true)}.
                    </div>
                )}
                {offerResponseStatus === "acceptance_expired" && (
                    <div className="bgv-offer-detail-notice bgv-offer-detail-notice--expired" role="status">
                        No response was received before the 48-hour deadline; the acceptance link has expired.
                    </div>
                )}
                {loi.offer_letter_response_remarks && (
                    <div className="bgv-offer-detail-remarks">
                        <strong>Candidate remarks</strong>
                        <p>{loi.offer_letter_response_remarks}</p>
                    </div>
                )}
                {loi.offer_letter_error && (
                    <div className="bgv-form-error" role="alert">{loi.offer_letter_error}</div>
                )}
                <div className="bgv-offer-detail-actions">
                    {permissions.can_manage_offer_letters && loi.offer_letter_has_pdf && loi.candidate_offer_letter_id && (
                        <>
                            <button
                                type="button"
                                className="bgv-secondary-action"
                                onClick={() => openOfferPdf(loi.candidate_offer_letter_id, "view", loi.offer_letter_reference)}
                            >
                                <Eye size={14} /> View Offer PDF
                            </button>
                            <button
                                type="button"
                                className="bgv-secondary-action"
                                onClick={() => openOfferPdf(loi.candidate_offer_letter_id, "download", loi.offer_letter_reference)}
                            >
                                <Download size={14} /> Download Offer PDF
                            </button>
                        </>
                    )}
                    {permissions.can_manage_offer_letters && ["eligible", "failed", "sent"].includes(offerStatus) && (
                        <button
                            type="button"
                            className="bgv-primary-action"
                            disabled={isSendingOffer}
                            onClick={handleOfferSend}
                        >
                            {isSendingOffer
                                ? <Loader2 className="bgv-detail-spinner" size={14} />
                                : offerStatus === "sent"
                                    ? <RefreshCw size={14} />
                                    : offerStatus === "failed"
                                        ? <RefreshCw size={14} />
                                        : <Send size={14} />}
                            {isSendingOffer
                                ? "Sending..."
                                : offerStatus === "sent"
                                    ? "Resend Offer Letter"
                                    : offerStatus === "failed"
                                        ? "Retry Offer Email"
                                        : "Send Offer Letter"}
                        </button>
                    )}
                    {permissions.can_manage_offer_letters && loi.approval_id && (
                        <button type="button" className="bgv-secondary-action" onClick={openOfferHistory}>
                            <History size={14} /> {offerHistory.open ? "Hide Offer History" : "View Offer History"}
                        </button>
                    )}
                </div>
                {offerHistory.open && (
                    <div className="bgv-offer-detail-history" aria-live="polite">
                        {offerHistory.loading ? (
                            <div className="bgv-history-empty"><Loader2 className="bgv-detail-spinner" size={15} /> Loading offer history...</div>
                        ) : offerHistory.entries.length === 0 ? (
                            <div className="bgv-history-empty">No offer letters have been generated.</div>
                        ) : (
                            offerHistory.entries.map((entry) => (
                                <article className="bgv-offer-detail-history-item" key={entry.id}>
                                    <div className="bgv-offer-detail-history-heading">
                                        <div>
                                            <strong>{entry.offer_type === "intern"
                                                ? "Internship Offer"
                                                : `${entry.offer_type === "fresher" ? "Trainee" : formatStatus(entry.offer_type)} Offer`}</strong>
                                            <span>{entry.reference} · Template version {entry.template_version}</span>
                                        </div>
                                        <StatusBadge status={entry.status} />
                                    </div>
                                    <div className="bgv-offer-detail-history-meta">
                                        <span>Generated {formatDate(entry.generated_at, true)}</span>
                                        <span>Sent {formatDate(entry.sent_at, true)}</span>
                                        <span>Email: {formatStatus(entry.email_status)}</span>
                                        <span>Joining {formatDate(entry.joining_date)}</span>
                                        {entry.response_expires_at && <span>Expires {formatDate(entry.response_expires_at, true)}</span>}
                                        {entry.responded_at && <span>Responded {formatDate(entry.responded_at, true)}</span>}
                                    </div>
                                    {entry.response_remarks && (
                                        <p className="bgv-offer-detail-remarks">
                                            <strong>Candidate remarks:</strong> {entry.response_remarks}
                                        </p>
                                    )}
                                    {permissions.can_manage_offer_letters && entry.has_pdf && (
                                        <div className="bgv-document-actions">
                                            <button type="button" onClick={() => openOfferPdf(entry.id, "view", entry.reference)}>
                                                <Eye size={14} /> View PDF
                                            </button>
                                            <button type="button" onClick={() => openOfferPdf(entry.id, "download", entry.reference)}>
                                                <Download size={14} /> Download PDF
                                            </button>
                                        </div>
                                    )}
                                </article>
                            ))
                        )}
                    </div>
                )}
            </section>

            <section className="bgv-detail-card">
                <div className="bgv-detail-section-heading">
                    <History size={18} />
                    <div>
                        <h2>BGV status history</h2>
                        <p>Case decisions and document requests are recorded here. Document review remarks appear with their files.</p>
                    </div>
                </div>
                {statusHistory.length === 0 ? (
                    <div className="bgv-history-empty">No BGV status changes have been recorded.</div>
                ) : (
                    <div className="bgv-history-cards-grid">
                        {statusHistory.map((history) => (
                            <article className="bgv-history-card bgv-history-item-card" key={history.id}>
                                <div className="bgv-history-heading">
                                    <div className="bgv-history-title-group">
                                        <span className="bgv-history-type">
                                            {history.type === "check"
                                                ? "Verification check"
                                                : history.type === "document_request"
                                                    ? "Additional document request"
                                                    : history.verification_category === "senior_hr_permission"
                                                        ? "Senior HR Permission"
                                                        : "BGV case"}
                                        </span>
                                        <strong>
                                            {history.type === "document_request"
                                                ? "Candidate correction requested"
                                                : history.verification_category === "senior_hr_permission"
                                                    ? "Permission requested for BGV decision"
                                                    : formatStatus(history.verification_category)}
                                        </strong>
                                    </div>
                                    <div className="bgv-history-meta">
                                        {history.type !== "document_request" && history.verification_category !== "senior_hr_permission" && (
                                            <div className="bgv-history-transition">
                                                <StatusBadge status={history.old_status || "not_recorded"} />
                                                <span aria-hidden="true">→</span>
                                                <StatusBadge status={history.new_status} />
                                            </div>
                                        )}
                                        <time>{formatDate(history.created_at, true)}</time>
                                    </div>
                                </div>
                                {history.remarks && (
                                    <div className="bgv-history-remarks">
                                        <p>{history.remarks}</p>
                                    </div>
                                )}
                                {history.exception_remarks && (
                                    <div className="bgv-history-exception">
                                        <strong>Authorized exception</strong>
                                        <p>{history.exception_remarks}</p>
                                        <small>
                                            Approved by {history.exception_approved_by_name || "N/A"}
                                            {history.exception_approved_at ? ` · ${formatDate(history.exception_approved_at, true)}` : ""}
                                        </small>
                                    </div>
                                )}
                                <div className="bgv-history-footer">
                                    <UserRound size={12} />
                                    <span>Reviewed by <strong>{history.reviewer_name || "N/A"}</strong></span>
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </section>

            <section className="bgv-detail-card">
                <div className="bgv-detail-section-heading">
                    <UserRound size={18} />
                    <h2>KYC Details</h2>
                </div>
                <div className="bgv-kyc-grid">
                    <article className="bgv-kyc-card">
                        <div className="bgv-kyc-card-heading">
                            <h3>Aadhaar</h3>
                            <DocumentVerificationBadge document={aadhaarDocument} />
                        </div>
                        <div className="bgv-kyc-fields">
                            <DetailField label="Name as on Aadhaar" value={loi.identity_verification?.submitted_name} />
                            <DetailField
                                label="Aadhaar number"
                                value={loi.identity_verification?.aadhaar_last_four
                                    ? `******** ${loi.identity_verification.aadhaar_last_four}`
                                    : null}
                            />
                            {aadhaarDocument && (
                                <>
                                    <DetailField
                                        label="Reviewer"
                                        value={aadhaarDocument.reviewer_name
                                            ? `${aadhaarDocument.reviewer_name}${aadhaarDocument.reviewed_at || aadhaarDocument.verified_at ? ` · ${formatDate(aadhaarDocument.reviewed_at || aadhaarDocument.verified_at, true)}` : ""}`
                                            : null}
                                    />
                                    <DetailField label="Remarks" value={aadhaarDocument.remarks} />
                                </>
                            )}
                        </div>
                        {aadhaarDocument && renderDocumentActions(aadhaarDocument)}
                    </article>
                    <article className="bgv-kyc-card">
                        <div className="bgv-kyc-card-heading">
                            <h3>PAN</h3>
                            <DocumentVerificationBadge document={panDocument} />
                        </div>
                        <div className="bgv-kyc-fields">
                            <DetailField label="Name as on PAN" value={loi.identity_verification?.pan_name} />
                            <DetailField label="PAN number" value={loi.identity_verification?.pan_number} />
                            {panDocument && (
                                <>
                                    <DetailField
                                        label="Reviewer"
                                        value={panDocument.reviewer_name
                                            ? `${panDocument.reviewer_name}${panDocument.reviewed_at || panDocument.verified_at ? ` · ${formatDate(panDocument.reviewed_at || panDocument.verified_at, true)}` : ""}`
                                            : null}
                                    />
                                    <DetailField label="Remarks" value={panDocument.remarks} />
                                </>
                            )}
                        </div>
                        {panDocument && renderDocumentActions(panDocument)}
                    </article>
                </div>
            </section>

            {(hasBankStatementDocuments || hasSupportingDocuments) && (
                <section className="bgv-detail-card">
                    <div className="bgv-detail-section-heading">
                        <FileText size={18} />
                        <h2>Documents</h2>
                    </div>
                    <div className="bgv-kyc-grid">
                        {hasBankStatementDocuments && (
                            <article className="bgv-kyc-card">
                                <div className="bgv-kyc-card-heading">
                                    <h3>Bank Statement</h3>
                                    <DocumentVerificationBadge document={bankStatementDocument} />
                                </div>
                                {bankStatementDocument ? (
                                    <>
                                        <div className="bgv-kyc-fields">
                                            <DetailField
                                                label="PDF password"
                                                value={loi.bank_statement?.pdf_password}
                                            />
                                            <DetailField
                                                label="Uploaded"
                                                value={formatDate(bankStatementDocument.uploaded_at, true)}
                                            />
                                            <DetailField
                                                label="Reviewer"
                                                value={bankStatementDocument.reviewer_name
                                                    ? `${bankStatementDocument.reviewer_name}${bankStatementDocument.reviewed_at || bankStatementDocument.verified_at ? ` · ${formatDate(bankStatementDocument.reviewed_at || bankStatementDocument.verified_at, true)}` : ""}`
                                                    : null}
                                            />
                                            <DetailField label="Remarks" value={bankStatementDocument.remarks} />
                                        </div>
                                        {renderDocumentActions(bankStatementDocument)}
                                    </>
                                ) : (
                                    <>
                                        <div className="bgv-kyc-fields">
                                            <DetailField
                                                label="PDF password"
                                                value={loi.bank_statement?.pdf_password}
                                            />
                                        </div>
                                        <p className="bgv-document-empty">
                                            No single combined bank statement PDF is on file. Request one from the candidate.
                                        </p>
                                    </>
                                )}
                            </article>
                        )}

                        {hasSupportingDocuments && (
                            <article className="bgv-kyc-card">
                                <div className="bgv-kyc-card-heading">
                                    <h3>Other Supporting Documents</h3>
                                    <DocumentVerificationBadge document={supportingSummaryDocument} />
                                </div>
                                <div className="bgv-supporting-doc-list">
                                    {supportingDocuments.map((document, idx) => (
                                        <div
                                            className={`bgv-supporting-doc-item${idx > 0 ? " bgv-supporting-doc-item--bordered" : ""}`}
                                            key={document.id}
                                        >
                                            {supportingDocuments.length > 1 && (
                                                <div className="bgv-kyc-card-heading">
                                                    <span className="bgv-supporting-doc-subtitle">{getDocumentLabel(document)}</span>
                                                    <DocumentVerificationBadge document={document} />
                                                </div>
                                            )}
                                            <div className="bgv-kyc-fields">
                                                <div className="bgv-detail-field">
                                                    <span>File</span>
                                                    <strong>{getDocumentLabel(document)}</strong>
                                                    <small className="bgv-doc-file-meta">
                                                        {document.mime_type || "File"} · {document.file_size ? `${Math.round(document.file_size / 1024)} KB` : "Size N/A"}
                                                    </small>
                                                </div>
                                                <DetailField
                                                    label="Uploaded"
                                                    value={formatDate(document.uploaded_at, true)}
                                                />
                                                <DetailField
                                                    label="Reviewer"
                                                    value={document.reviewer_name
                                                        ? `${document.reviewer_name}${document.reviewed_at || document.verified_at ? ` · ${formatDate(document.reviewed_at || document.verified_at, true)}` : ""}`
                                                        : null}
                                                />
                                                <DetailField label="Remarks" value={document.remarks} />
                                            </div>
                                            {renderDocumentActions(document)}
                                        </div>
                                    ))}
                                </div>
                            </article>
                        )}
                    </div>
                </section>
            )}

            {isPermissionModalOpen && (
                <div
                    className="bgv-modal-overlay"
                    role="presentation"
                    onClick={() => !isSendingPermission && setIsPermissionModalOpen(false)}
                >
                    <form
                        className="bgv-action-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="bgv-permission-modal-title"
                        onSubmit={submitSeniorHrPermission}
                        onClick={(event) => event.stopPropagation()}
                    >
                        <header>
                            <div>
                                <h2 id="bgv-permission-modal-title">Request Senior HR Permission</h2>
                                <p>Send an email to Senior HR confirming all documents are checked so they can log in and update the BGV status.</p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsPermissionModalOpen(false)}
                                aria-label="Close dialog"
                                disabled={isSendingPermission}
                            >
                                <X size={19} />
                            </button>
                        </header>
                        <div className="bgv-modal-fields">
                            <label>
                                <span>Candidate name</span>
                                <input value={application.full_name} disabled />
                            </label>
                            <label>
                                <span>Current status</span>
                                <input value={formatStatus(bgvCase.status)} disabled />
                            </label>
                            <label className="bgv-modal-full">
                                <span>HR remarks <b>*</b></span>
                                <textarea
                                    value={permissionForm.remarks}
                                    onChange={(event) => setPermissionForm({ remarks: event.target.value })}
                                    rows={3}
                                    maxLength={2000}
                                    placeholder="Example: All documents have been verified. Please review and update the BGV status."
                                    required
                                />
                            </label>
                            <div className="bgv-reviewer-readonly bgv-modal-full">
                                <span>Requested by</span>
                                <strong>{reviewerName}</strong>
                            </div>
                            {permissionError && <p className="bgv-form-error bgv-modal-full" role="alert">{permissionError}</p>}
                        </div>
                        <footer>
                            <button
                                type="button"
                                className="bgv-secondary-action"
                                onClick={() => setIsPermissionModalOpen(false)}
                                disabled={isSendingPermission}
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                className="bgv-primary-action"
                                disabled={!permissionForm.remarks.trim() || isSendingPermission}
                            >
                                {isSendingPermission ? <Loader2 className="bgv-detail-spinner" size={15} /> : <Mail size={15} />}
                                {isSendingPermission ? "Sending..." : "Send to Senior HR"}
                            </button>
                        </footer>
                    </form>
                </div>
            )}

            {isStatusModalOpen && (
                <div className="bgv-modal-overlay" role="presentation" onClick={() => !isSavingStatus && setIsStatusModalOpen(false)}>
                    <form
                        className="bgv-action-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="bgv-status-modal-title"
                        onSubmit={submitCaseStatus}
                        onClick={(event) => event.stopPropagation()}
                    >
                        <header>
                            <div>
                                <h2 id="bgv-status-modal-title">Update BGV status</h2>
                                <p>Record the decision and mandatory reviewer remarks.</p>
                            </div>
                            <button type="button" onClick={() => setIsStatusModalOpen(false)} aria-label="Close dialog" disabled={isSavingStatus}>
                                <X size={19} />
                            </button>
                        </header>
                        <div className="bgv-modal-fields">
                            <label>
                                <span>Candidate name</span>
                                <input value={application.full_name} disabled />
                            </label>
                            <label>
                                <span>Current status</span>
                                <input value={formatStatus(bgvCase.status)} disabled />
                            </label>
                            <fieldset className="bgv-modal-full bgv-review-result">
                                <legend>New status <b>*</b></legend>
                                <div className="bgv-review-result-options">
                                    {BGV_STATUSES.map((status) => (
                                        <label className="bgv-review-result-option" key={status.value}>
                                            <input
                                                type="radio"
                                                name="bgv_status"
                                                value={status.value}
                                                checked={statusForm.status === status.value}
                                                onChange={(event) => setStatusForm((previous) => ({
                                                    ...previous,
                                                    status: event.target.value,
                                                }))}
                                                required
                                            />
                                            <span>{status.label}</span>
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <label className="bgv-review-confirmation bgv-modal-full">
                                <input
                                    type="checkbox"
                                    checked={Boolean(statusForm.documents_checked)}
                                    onChange={(event) => setStatusForm((previous) => ({
                                        ...previous,
                                        documents_checked: event.target.checked,
                                    }))}
                                    required
                                />
                                <span>Yes, I have checked all the documents <b>*</b></span>
                            </label>
                            <label className="bgv-modal-full">
                                <span>Senior HR remarks <b>*</b></span>
                                <textarea
                                    value={statusForm.remarks}
                                    onChange={(event) => setStatusForm((previous) => ({ ...previous, remarks: event.target.value }))}
                                    rows={3}
                                    maxLength={2000}
                                    required
                                />
                            </label>
                            <div className="bgv-reviewer-readonly bgv-modal-full">
                                <span>Senior HR / Reviewer name</span>
                                <strong>{reviewerName}</strong>
                            </div>
                            {statusError && <p className="bgv-form-error bgv-modal-full" role="alert">{statusError}</p>}
                        </div>
                        <footer>
                            <button type="button" className="bgv-secondary-action" onClick={() => setIsStatusModalOpen(false)} disabled={isSavingStatus}>
                                Cancel
                            </button>
                            <button type="submit" className="bgv-primary-action" disabled={caseStatusCannotSubmit || isSavingStatus}>
                                {isSavingStatus ? <Loader2 className="bgv-detail-spinner" size={15} /> : <Save size={15} />}
                                {isSavingStatus ? "Saving..." : "Submit status"}
                            </button>
                        </footer>
                    </form>
                </div>
            )}

            {isDocumentRequestOpen && (
                <div
                    className="bgv-modal-overlay"
                    role="presentation"
                    onClick={() => !isSavingDocumentRequest && setIsDocumentRequestOpen(false)}
                >
                    <form
                        className="bgv-action-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="bgv-document-request-title"
                        onSubmit={submitDocumentRequest}
                        onClick={(event) => event.stopPropagation()}
                    >
                        <header>
                            <div>
                                <h2 id="bgv-document-request-title">Request candidate documents</h2>
                                <p>A new signed, expiring upload link will be sent to the candidate.</p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsDocumentRequestOpen(false)}
                                aria-label="Close dialog"
                                disabled={isSavingDocumentRequest}
                            >
                                <X size={19} />
                            </button>
                        </header>
                        <div className="bgv-modal-fields">
                            <label>
                                <span>Candidate name</span>
                                <input value={application.full_name} disabled />
                            </label>
                            <label>
                                <span>Current status</span>
                                <input value={formatStatus(bgvCase.status)} disabled />
                            </label>
                            <label className="bgv-modal-full">
                                <span>Correction or request remarks <b>*</b></span>
                                <textarea
                                    value={documentRequestForm.remarks}
                                    onChange={(event) => setDocumentRequestForm((previous) => ({
                                        ...previous,
                                        remarks: event.target.value,
                                    }))}
                                    rows={3}
                                    maxLength={2000}
                                    required
                                />
                            </label>
                            <label className="bgv-modal-full">
                                <span>Additional documents (one per line)</span>
                                <textarea
                                    value={documentRequestForm.requested_documents}
                                    onChange={(event) => setDocumentRequestForm((previous) => ({
                                        ...previous,
                                        requested_documents: event.target.value,
                                    }))}
                                    rows={3}
                                    maxLength={2550}
                                    placeholder="Example: Updated Aadhaar document or bank statement"
                                />
                            </label>
                            <div className="bgv-reviewer-readonly bgv-modal-full">
                                <span>Reviewer name</span>
                                <strong>{reviewerName}</strong>
                            </div>
                            {documentRequestError && (
                                <p className="bgv-form-error bgv-modal-full" role="alert">{documentRequestError}</p>
                            )}
                        </div>
                        <footer>
                            <button
                                type="button"
                                className="bgv-secondary-action"
                                onClick={() => setIsDocumentRequestOpen(false)}
                                disabled={isSavingDocumentRequest}
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                className="bgv-primary-action"
                                disabled={!documentRequestForm.remarks.trim() || isSavingDocumentRequest}
                            >
                                {isSavingDocumentRequest
                                    ? <Loader2 className="bgv-detail-spinner" size={15} />
                                    : <Save size={15} />}
                                {isSavingDocumentRequest ? "Sending..." : "Send request"}
                            </button>
                        </footer>
                    </form>
                </div>
            )}

            {selectedDocument && (
                <div
                    className="bgv-modal-overlay"
                    role="presentation"
                    onClick={() => !isSavingDocumentReview && setSelectedDocument(null)}
                >
                    <form
                        className="bgv-action-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="bgv-document-review-title"
                        onSubmit={submitDocumentReview}
                        onClick={(event) => event.stopPropagation()}
                    >
                        <header>
                            <div>
                                <h2 id="bgv-document-review-title">
                                    {isBankStatementDocument(selectedDocument)
                                        ? "Review bank statement"
                                        : "Review candidate document"}
                                </h2>
                                <p>
                                    {isBankStatementDocument(selectedDocument)
                                        ? "Confirm careful review, choose the result, and record remarks."
                                        : "Choose the verification result and record reviewer remarks."}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setSelectedDocument(null)}
                                aria-label="Close dialog"
                                disabled={isSavingDocumentReview}
                            >
                                <X size={19} />
                            </button>
                        </header>
                        <div className="bgv-modal-fields">
                            <label>
                                <span>Document</span>
                                <input value={getDocumentLabel(selectedDocument)} disabled />
                            </label>
                            <label>
                                <span>Candidate</span>
                                <input value={application.full_name} disabled />
                            </label>
                            {requiresCarefulReview(selectedDocument) && (
                                <label className="bgv-modal-full bgv-review-confirmation">
                                    <input
                                        type="checkbox"
                                        checked={documentReviewForm.carefully_reviewed}
                                        onChange={(event) => setDocumentReviewForm((previous) => ({
                                            ...previous,
                                            carefully_reviewed: event.target.checked,
                                        }))}
                                        required
                                    />
                                    <span>{getCarefulReviewPrompt(selectedDocument)} <b>*</b></span>
                                </label>
                            )}
                            <fieldset className="bgv-modal-full bgv-review-result">
                                <legend>Verification result <b>*</b></legend>
                                <div className="bgv-review-result-options">
                                    {DOCUMENT_REVIEW_STATUSES.map((status) => (
                                        <label className="bgv-review-result-option" key={status.value}>
                                            <input
                                                type="radio"
                                                name="document_review_status"
                                                value={status.value}
                                                checked={documentReviewForm.status === status.value}
                                                onChange={(event) => setDocumentReviewForm((previous) => ({
                                                    ...previous,
                                                    status: event.target.value,
                                                }))}
                                                required
                                            />
                                            <span>{status.label}</span>
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <label className="bgv-modal-full">
                                <span>Reviewer remarks <b>*</b></span>
                                <textarea
                                    value={documentReviewForm.remarks}
                                    onChange={(event) => setDocumentReviewForm((previous) => ({
                                        ...previous,
                                        remarks: event.target.value,
                                    }))}
                                    rows={3}
                                    maxLength={2000}
                                    required
                                />
                            </label>
                            {documentReviewError && (
                                <p className="bgv-form-error bgv-modal-full" role="alert">{documentReviewError}</p>
                            )}
                        </div>
                        <footer>
                            <button
                                type="button"
                                className="bgv-secondary-action"
                                onClick={() => setSelectedDocument(null)}
                                disabled={isSavingDocumentReview}
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                className="bgv-primary-action"
                                disabled={
                                    !documentReviewForm.status
                                    || !documentReviewForm.remarks.trim()
                                    || (
                                        requiresCarefulReview(selectedDocument)
                                        && !documentReviewForm.carefully_reviewed
                                    )
                                    || isSavingDocumentReview
                                }
                            >
                                {isSavingDocumentReview
                                    ? <Loader2 className="bgv-detail-spinner" size={15} />
                                    : <Save size={15} />}
                                {isSavingDocumentReview ? "Saving..." : "Submit review"}
                            </button>
                        </footer>
                    </form>
                </div>
            )}

            {preview && (
                <div className="bgv-preview-overlay" role="presentation" onClick={closePreview}>
                    <section
                        className="bgv-preview-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-label={`Preview ${preview.name}`}
                        onClick={(event) => event.stopPropagation()}
                    >
                        <header>
                            <strong>{preview.name}</strong>
                            <button type="button" onClick={closePreview} aria-label="Close preview"><X size={20} /></button>
                        </header>
                        {preview.mime_type === "application/pdf" ? (
                            <iframe src={preview.url} title={preview.name} />
                        ) : (
                            <img src={preview.url} alt={preview.name} />
                        )}
                    </section>
                </div>
            )}
        </main>
    );
}

export default BgvCandidateDetails;
