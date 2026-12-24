import React, { useEffect, useState } from "react";
import {
    ArrowLeft,
    BriefcaseBusiness,
    Building2,
    CalendarDays,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    FileText,
    Loader2,
    Pencil,
    ShieldCheck,
    UserCheck,
    UserRound,
    X,
    XCircle,
} from "lucide-react";
import api from "../../../../services/api";
import sweetAlert from "../../../../utils/sweetAlert";
import "../applications/Applications.css";
import "./Candidates.css";

const formatStatus = (value) => value
    ? value.replace(/_/g, " ").replace(/\b\w/g, (letter) => letter.toUpperCase())
    : "N/A";

const formatBgvStatus = (status) => {
    if (status === "approved") return "Accepted";
    if (status === "rejected") return "Rejected";

    return formatStatus(status);
};

const displayValue = (value) => (
    value === null || value === undefined || value === "" ? "N/A" : value
);

const formatDateTime = (value) => {
    if (!value) return "N/A";

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return "N/A";

    return date.toLocaleString("en-IN", {
        day: "2-digit",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    });
};

const getStoredCompany = () => {
    try {
        const raw = localStorage.getItem("active_company") || sessionStorage.getItem("active_company");
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
};

const isPreviewable = (mimeType = "") => mimeType === "application/pdf" || mimeType.startsWith("image/");

function DetailCard({ title, icon: Icon, fields }) {
    return (
        <section className="candidate-detail-section">
            <header className="candidate-detail-section-heading">
                <span className="candidate-detail-section-icon"><Icon size={18} /></span>
                <h2>{title}</h2>
            </header>
            <div className="candidate-detail-fields">
                {fields.map(({ label, value, wide = false }) => (
                    <div className={`candidate-detail-field${wide ? " candidate-detail-field--wide" : ""}`} key={label}>
                        <span>{label}</span>
                        <strong>{displayValue(value)}</strong>
                    </div>
                ))}
            </div>
        </section>
    );
}

function KycStatusBadge({ status }) {
    const normalizedStatus = status === "not_verified" || status === "rejected"
        ? "not_verified"
        : status || "not_submitted";
    const statusLabels = {
        verified: "Verified",
        pending: "Pending",
        not_verified: "Not Verified",
        not_submitted: "Not Submitted",
    };
    const StatusIcon = normalizedStatus === "verified"
        ? CheckCircle2
        : normalizedStatus === "pending"
            ? Clock
            : normalizedStatus === "not_verified"
                ? XCircle
                : ShieldCheck;

    return (
        <span className={`candidate-kyc-status candidate-kyc-status--${normalizedStatus}`}>
            <StatusIcon size={14} />
            {statusLabels[normalizedStatus] || formatStatus(normalizedStatus)}
        </span>
    );
}

function KycDocumentCard({ title, document, fallbackStatus, fields, onDocumentAction, activeActionId }) {
    const status = document?.verification_status || fallbackStatus;
    const reviewerDetails = [
        document?.reviewer_name,
        document?.reviewed_at ? formatDateTime(document.reviewed_at) : null,
    ].filter(Boolean);
    const canPreview = isPreviewable(document?.mime_type || "");

    return (
        <section className="candidate-kyc-card">
            <header className="candidate-kyc-card-heading">
                <h3>{title}</h3>
                <KycStatusBadge status={status} />
            </header>
            <div className="candidate-kyc-fields">
                {fields.map(({ label, value }) => (
                    <div className="candidate-kyc-field" key={label}>
                        <span>{label}</span>
                        <strong>{displayValue(value)}</strong>
                    </div>
                ))}
                <div className="candidate-kyc-field">
                    <span>Reviewer</span>
                    <strong>{reviewerDetails.length ? reviewerDetails.join(" · ") : "N/A"}</strong>
                </div>
                <div className="candidate-kyc-field">
                    <span>Remarks</span>
                    <strong>{displayValue(document?.remarks)}</strong>
                </div>
            </div>
            <div className="candidate-kyc-actions">
                <button
                    type="button"
                    onClick={() => onDocumentAction(document, "view")}
                    disabled={!document?.id || !canPreview || activeActionId === document.id}
                    title={canPreview ? "View document" : "Preview is not available for this file"}
                >
                    {activeActionId === document?.id ? <Loader2 className="candidates-spinner" size={15} /> : <Eye size={16} />}
                    View
                </button>
                <button
                    type="button"
                    onClick={() => onDocumentAction(document, "download")}
                    disabled={!document?.id || activeActionId === document.id}
                >
                    {activeActionId === document?.id ? <Loader2 className="candidates-spinner" size={15} /> : <Download size={16} />}
                    Download
                </button>
            </div>
        </section>
    );
}

export default function CandidateDetails({ navigateTo, candidateId, company }) {
    const activeCompany = company || getStoredCompany();
    const headers = activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {};
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [documentActionId, setDocumentActionId] = useState(null);
    const [preview, setPreview] = useState(null);

    useEffect(() => {
        const load = async () => {
            try {
                const response = await api.get(`/company/candidates/${candidateId}`, {
                    params: { company_id: activeCompany?.id },
                    headers,
                });
                setData(response.data.data);
            } catch (error) {
                sweetAlert.error(error.response?.data?.message || "Unable to load candidate details.");
            } finally {
                setLoading(false);
            }
        };
        load();
    }, [candidateId, activeCompany?.id]);

    useEffect(() => () => {
        if (preview?.url) {
            URL.revokeObjectURL(preview.url);
        }
    }, [preview]);

    const openOffer = async (action) => {
        const offerWindow = action === "view" ? window.open("", "_blank") : null;
        if (action === "view" && !offerWindow) {
            sweetAlert.error("Allow pop-ups to view the offer letter.");
            return;
        }

        try {
            const response = await api.get(`/company/candidates/${candidateId}/offer-letter/${action}`, {
                params: { company_id: activeCompany?.id },
                headers,
                responseType: "blob",
            });
            const url = URL.createObjectURL(response.data);
            if (action === "view") {
                offerWindow.location.href = url;
            } else {
                const link = document.createElement("a");
                link.href = url;
                link.download = `offer-letter-${data.offer.reference || candidateId}.pdf`;
                document.body.appendChild(link);
                link.click();
                link.remove();
            }
            window.setTimeout(() => URL.revokeObjectURL(url), 30000);
        } catch (error) {
            offerWindow?.close();
            sweetAlert.error(error.response?.data?.message || "Unable to access the offer letter.");
        }
    };

    const handleKycDocumentAction = async (document, action) => {
        if (!document?.id || !data?.application?.id || !data?.loi?.id || documentActionId) return;

        setDocumentActionId(document.id);
        try {
            const response = await api.get(
                `/company/hiring-process/applications/${data.application.id}/loi-submissions/${data.loi.id}/documents/${document.id}/download`,
                {
                    params: { company_id: activeCompany?.id },
                    headers,
                    responseType: "blob",
                }
            );
            const mimeType = response.data.type || document.mime_type || "application/octet-stream";
            const url = URL.createObjectURL(response.data);
            const label = document.document_type === "pan_card" ? "PAN card" : "Aadhaar document";

            if (action === "view") {
                if (!isPreviewable(mimeType)) {
                    URL.revokeObjectURL(url);
                    sweetAlert.info("Preview is not available for this file type. Use Download instead.");
                    return;
                }

                setPreview({ url, mimeType, label });
                return;
            }

            const anchor = window.document.createElement("a");
            anchor.href = url;
            anchor.download = `${label.toLowerCase().replace(/\s+/g, "-")}-${document.id}`;
            window.document.body.appendChild(anchor);
            anchor.click();
            anchor.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 30000);
        } catch (error) {
            sweetAlert.error(error.response?.status === 404
                ? "This KYC document is no longer available."
                : "Unable to access this KYC document.");
        } finally {
            setDocumentActionId(null);
        }
    };

    const closePreview = () => setPreview(null);

    if (loading) return <div className="candidates-loading"><Loader2 className="candidates-spinner" size={30} /> Loading candidate...</div>;
    if (!data) return null;

    const candidate = data.candidate;
    const kycDocuments = data.kyc_documents || {};
    const detailsCards = [
        {
            title: "Personal Details",
            icon: UserRound,
            fields: [
                { label: "Candidate Code", value: candidate.candidate_code },
                { label: "Name", value: candidate.candidate_name },
                { label: "Email Address", value: candidate.email },
                { label: "Mobile Number", value: candidate.phone },
                { label: "Address", value: candidate.address, wide: true },
            ],
        },
        {
            title: "Employment Details",
            icon: BriefcaseBusiness,
            fields: [
                { label: "Department", value: data.application?.department?.name },
                { label: "Designation", value: data.application?.designation?.name },
                { label: "Grade", value: data.grade?.grade_name },
                { label: "Employment Type", value: candidate.employment_type },
                { label: "Proposed Salary", value: candidate.proposed_salary },
                { label: "BGV Status", value: formatBgvStatus(candidate.bgv_status) },
            ],
        },
        {
            title: "Joining Details",
            icon: CalendarDays,
            fields: [
                { label: "Joining Date", value: candidate.joining_date },
                { label: "Employee Status", value: formatStatus(candidate.candidate_status) },
                { label: "Offer Status", value: formatStatus(candidate.offer_status) },
            ],
        },
        {
            title: "Offer Letter Details",
            icon: FileText,
            fields: [
                { label: "Offer Type", value: formatStatus(data.offer?.offer_type) },
                { label: "Sent Date", value: formatDateTime(data.offer?.sent_at) },
                { label: "Response", value: formatStatus(data.offer?.status) },
                { label: "Remarks", value: data.offer?.response_remarks, wide: true },
            ],
        },
        {
            title: "Reporting Manager",
            icon: UserCheck,
            fields: [
                { label: "Name", value: data.reporting_manager?.name },
                { label: "Email Address", value: data.reporting_manager?.email },
                { label: "Designation", value: data.reporting_manager?.designation },
            ],
        },
        {
            title: "Employee Login Account",
            icon: ShieldCheck,
            fields: [
                { label: "Login Email", value: candidate.login_email },
                { label: "Account Status", value: formatStatus(candidate.account_status) },
            ],
        },
    ];

    return (
        <div className="applications-page candidate-details-page">
            <div className="applications-page-header">
                <div className="applications-breadcrumb">
                    <button type="button" onClick={() => navigateTo("/company/dashboard")} className="applications-breadcrumb-home" aria-label="Dashboard">
                        <Building2 size={15} />
                    </button>
                    <span>/</span>
                    <span className="applications-breadcrumb-parent">Hiring Process</span>
                    <span>/</span>
                    <button type="button" className="applications-breadcrumb-home" onClick={() => navigateTo("/company/candidates")}>Candidates</button>
                    <span>/</span>
                    <span className="applications-breadcrumb-current">Candidate Details</span>
                </div>
                <div className="applications-header-row">
                    <div className="applications-title-section">
                        <div className="applications-title-icon"><UserCheck size={28} /></div>
                        <div>
                            <h1>{candidate.candidate_name}</h1>
                            <p>{candidate.candidate_code || "Candidate record"} · {formatStatus(candidate.candidate_status)}</p>
                        </div>
                    </div>
                    <button type="button" className="applications-add-button" onClick={() => navigateTo("/company/candidates")}>
                        <ArrowLeft size={16} /> Back to Candidates
                    </button>
                </div>
            </div>
            <div className="candidate-detail-toolbar">
                <div>
                    <span className="candidate-detail-toolbar-label">Candidate record</span>
                    <strong>{candidate.candidate_code || "Candidate details"}</strong>
                </div>
                <div className="candidate-detail-actions">
                    <button type="button" onClick={() => navigateTo(`/company/candidates/${candidateId}/edit`)}>
                        <Pencil size={15} /> Edit Candidate
                    </button>
                    <button type="button" onClick={() => openOffer("view")} disabled={!data.offer_has_pdf}>
                        <Eye size={15} /> View Offer Letter
                    </button>
                    <button type="button" onClick={() => openOffer("download")} disabled={!data.offer_has_pdf}>
                        <Download size={15} /> Download Offer Letter
                    </button>
                </div>
            </div>

            <main className="candidate-details-content">
                <section className="candidate-detail-section candidate-detail-kyc-section">
                    <header className="candidate-detail-section-heading">
                        <span className="candidate-detail-section-icon"><UserRound size={18} /></span>
                        <div>
                            <h2>KYC Details</h2>
                            <p>Identity information and document review</p>
                        </div>
                    </header>
                    <div className="candidate-kyc-grid">
                        <KycDocumentCard
                            title="Aadhaar"
                            document={kycDocuments.aadhaar}
                            fallbackStatus={data.loi?.identity_verification_status}
                            activeActionId={documentActionId}
                            onDocumentAction={handleKycDocumentAction}
                            fields={[
                                { label: "Name as on Aadhaar", value: candidate.aadhaar_name },
                                { label: "Aadhaar Number", value: candidate.aadhaar_last_four ? `******** ${candidate.aadhaar_last_four}` : null },
                            ]}
                        />
                        <KycDocumentCard
                            title="PAN"
                            document={kycDocuments.pan}
                            activeActionId={documentActionId}
                            onDocumentAction={handleKycDocumentAction}
                            fields={[
                                { label: "Name as on PAN", value: candidate.pan_name },
                                { label: "PAN Number", value: candidate.pan_number },
                            ]}
                        />
                    </div>
                </section>

                <div className="candidate-detail-grid">
                    {detailsCards.map((card) => <DetailCard key={card.title} {...card} />)}
                </div>
            </main>

            {preview && (
                <div className="candidate-document-preview-backdrop" role="presentation" onClick={closePreview}>
                    <section
                        className="candidate-document-preview"
                        role="dialog"
                        aria-modal="true"
                        aria-label={`Preview ${preview.label}`}
                        onClick={(event) => event.stopPropagation()}
                    >
                        <header>
                            <div><FileText size={17} /><strong>{preview.label}</strong></div>
                            <button type="button" onClick={closePreview} aria-label="Close preview"><X size={20} /></button>
                        </header>
                        {preview.mimeType === "application/pdf"
                            ? <iframe src={preview.url} title={preview.label} />
                            : <img src={preview.url} alt={preview.label} />}
                    </section>
                </div>
            )}
        </div>
    );
}
