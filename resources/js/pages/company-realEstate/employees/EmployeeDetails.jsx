import React, { useEffect, useRef, useState } from "react";
import {
    ArrowLeft,
    Ban,
    Banknote,
    BriefcaseBusiness,
    Building2,
    CalendarDays,
    CheckCircle2,
    Download,
    Eye,
    FileText,
    Loader2,
    KeyRound,
    MoreVertical,
    Pencil,
    ShieldCheck,
    UserRound,
    UsersRound,
    X,
} from "lucide-react";
import api from "../../../services/api";
import sweetAlert from "../../../utils/sweetAlert";
import "../hiring-process/applications/Applications.css";
import "../hiring-process/candidates/Candidates.css";

const getStoredCompany = () => {
    try {
        const raw = localStorage.getItem("active_company") || sessionStorage.getItem("active_company");
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
};

const displayValue = (value) => (
    value === null || value === undefined || value === "" ? "N/A" : value
);

const formatDate = (value) => {
    if (!value) return "N/A";

    const date = new Date(`${value}T00:00:00`);
    if (Number.isNaN(date.getTime())) return "N/A";

    return date.toLocaleDateString("en-IN", {
        day: "2-digit",
        month: "short",
        year: "numeric",
    });
};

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

const formatStatus = (value) => value
    ? value.replace(/_/g, " ").replace(/\b\w/g, (letter) => letter.toUpperCase())
    : "N/A";

const formatExperience = (years, months) => {
    if (years === null || years === undefined) return "N/A";

    const yearCount = Number(years);
    const monthCount = Number(months || 0);
    const yearLabel = `${yearCount} ${yearCount === 1 ? "year" : "years"}`;

    return monthCount ? `${yearLabel}, ${monthCount} ${monthCount === 1 ? "month" : "months"}` : yearLabel;
};

const formatFileSize = (size) => {
    if (!size) return "Size not available";
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;

    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
};

const documentLabels = {
    photo: "Passport-size photo",
    education_certificate: "Highest education certificate",
    cancelled_cheque: "Cancelled cheque",
    relieving_letter: "Relieving letter",
};

function DetailCard({ title, icon: Icon, fields }) {
    return (
        <section className="candidate-detail-section">
            <header className="candidate-detail-section-heading">
                <span className="candidate-detail-section-icon"><Icon size={18} /></span>
                <h2>{title}</h2>
            </header>
            <table className="employee-detail-table">
                <tbody>
                    {fields.map(({ label, value, wide = false }) => (
                        <tr key={label} className={wide ? "employee-detail-table-row--wide" : ""}>
                            <th scope="row">{label}</th>
                            <td>{displayValue(value)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </section>
    );
}

function isPreviewable(mimeType = "") {
    return mimeType === "application/pdf" || mimeType.startsWith("image/");
}

export default function EmployeeDetails({ navigateTo, employeeId, company }) {
    const activeCompany = company || getStoredCompany();
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [documentActionId, setDocumentActionId] = useState(null);
    const [preview, setPreview] = useState(null);
    const [photoUrl, setPhotoUrl] = useState("");
    const [photoLoading, setPhotoLoading] = useState(false);
    const [actionMenuOpen, setActionMenuOpen] = useState(false);
    const [actionMenuPosition, setActionMenuPosition] = useState({ top: 0, left: 0 });
    const actionMenuRef = useRef(null);
    const [approvalModal, setApprovalModal] = useState({
        open: false,
        otpSent: false,
        otp: "",
        sending: false,
        verifying: false,
    });

    useEffect(() => {
        let isMounted = true;

        const loadEmployee = async () => {
            setLoading(true);
            try {
                const response = await api.get(`/company/employees/${employeeId}`, {
                    params: { company_id: activeCompany?.id },
                    headers: activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {},
                });
                if (isMounted) {
                    setData(response.data.data);
                }
            } catch (error) {
                if (isMounted) {
                    sweetAlert.error(error.response?.data?.message || "Unable to load employee details.");
                    setData(null);
                }
            } finally {
                if (isMounted) {
                    setLoading(false);
                }
            }
        };

        loadEmployee();

        return () => {
            isMounted = false;
        };
    }, [activeCompany?.id, employeeId]);

    useEffect(() => () => {
        if (preview?.url) {
            URL.revokeObjectURL(preview.url);
        }
    }, [preview]);

    useEffect(() => {
        const handleOutside = (event) => {
            if (actionMenuRef.current && !actionMenuRef.current.contains(event.target)) {
                setActionMenuOpen(false);
            }
        };
        document.addEventListener("click", handleOutside);
        return () => document.removeEventListener("click", handleOutside);
    }, []);

    const toggleActionMenu = (event) => {
        event.stopPropagation();
        if (actionMenuOpen) {
            setActionMenuOpen(false);
            return;
        }
        const rect = event.currentTarget.getBoundingClientRect();
        setActionMenuPosition({
            top: rect.bottom + 6,
            left: Math.max(10, rect.right - 175),
        });
        setActionMenuOpen(true);
    };

    const updateEmployeeStatus = async () => {
        if (!data) return;
        const employee = data.employee;
        const nextStatus = employee.status === "active" ? "inactive" : "active";
        if (nextStatus === "active" && !employee.employment_form_submitted_at) {
            sweetAlert.error("The employee must submit the employment details form before activation.");
            setActionMenuOpen(false);
            return;
        }
        const confirmed = await sweetAlert.confirm(
            nextStatus === "active" ? "Activate Employee?" : "Inactive Employee?",
            `Set ${employee.name || "this employee"} to ${nextStatus === "active" ? "Active" : "Inactive"}?`,
            nextStatus === "active" ? "Yes, Activate" : "Yes, Set Inactive"
        );
        if (!confirmed) return;

        try {
            await api.patch(
                `/company/employees/${employeeId}/status`,
                { status: nextStatus },
                {
                    params: { company_id: activeCompany?.id },
                    headers: activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {},
                }
            );
            await sweetAlert.success(`Employee is now ${nextStatus}.`);
            setData((current) => current ? {
                ...current,
                employee: {
                    ...current.employee,
                    status: nextStatus,
                },
            } : current);
        } catch (error) {
            sweetAlert.error(error.response?.data?.message || "Unable to update employee status.");
        } finally {
            setActionMenuOpen(false);
        }
    };

    const sendApprovalOtp = async () => {
        if (approvalModal.sending) return;
        setApprovalModal((current) => ({ ...current, sending: true }));
        try {
            await api.post(
                `/company/employees/${employeeId}/approval/send-otp`,
                {},
                {
                    params: { company_id: activeCompany?.id },
                    headers: activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {},
                }
            );
            setApprovalModal((current) => ({ ...current, otpSent: true, sending: false }));
        } catch (error) {
            sweetAlert.error(error.response?.data?.message || "Unable to send approval OTP.");
            setApprovalModal((current) => ({ ...current, sending: false }));
        }
    };

    const verifyApprovalOtp = async () => {
        if (approvalModal.verifying) return;
        if (!/^\d{6}$/.test(approvalModal.otp)) {
            sweetAlert.error("Enter the 6-digit OTP.");
            return;
        }
        setApprovalModal((current) => ({ ...current, verifying: true }));
        try {
            await api.post(
                `/company/employees/${employeeId}/approval/verify`,
                { otp: approvalModal.otp },
                {
                    params: { company_id: activeCompany?.id },
                    headers: activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {},
                }
            );
            setApprovalModal({ open: false, otpSent: false, otp: "", sending: false, verifying: false });
            setData((current) => current ? {
                ...current,
                employee: {
                    ...current.employee,
                    approval_status: "approved",
                    status: "active",
                },
            } : current);
            await sweetAlert.success("Employee approved successfully.");
        } catch (error) {
            sweetAlert.error(error.response?.data?.message || "OTP verification failed.");
            setApprovalModal((current) => ({ ...current, verifying: false }));
        }
    };

    useEffect(() => {
        let isMounted = true;
        let objectUrl = "";

        if (!data) {
            setPhotoUrl("");
            setPhotoLoading(false);
            return () => {};
        }

        const photoDocument = (data.documents || []).find(
            (document) => document.document_type === "photo"
        );

        if (!photoDocument) {
            setPhotoUrl("");
            setPhotoLoading(false);
            return () => {};
        }

        setPhotoLoading(true);
        api.get(
            `/company/employees/${employeeId}/documents/${photoDocument.id}/view`,
            {
                params: { company_id: activeCompany?.id },
                headers: activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {},
                responseType: "blob",
            }
        ).then((response) => {
            if (!isMounted) return;
            objectUrl = URL.createObjectURL(response.data);
            setPhotoUrl(objectUrl);
        }).catch(() => {
            if (isMounted) {
                setPhotoUrl("");
            }
        }).finally(() => {
            if (isMounted) {
                setPhotoLoading(false);
            }
        });

        return () => {
            isMounted = false;
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
            }
        };
    }, [activeCompany?.id, data, employeeId]);

    const handleDocumentAction = async (document, action) => {
        if (documentActionId) return;

        setDocumentActionId(document.id);
        try {
            let endpoint;
            let requestConfig = {
                params: { company_id: activeCompany?.id },
                headers: activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {},
                responseType: "blob",
            };

            if (document.source === "loi") {
                endpoint = `/company/hiring-process/applications/${document.application_id}/loi-submissions/${document.loi_submission_id}/documents/${document.id}/download`;
            } else if (document.source === "application") {
                endpoint = document.document_type === "resume"
                    ? `/company/hiring-process/applications-resume/${document.application_id}`
                    : `/company/hiring-process/applications-document/${document.application_id}`;
                requestConfig = {
                    ...requestConfig,
                    params: {
                        company_id: activeCompany?.id,
                        type: document.document_type,
                        download: action === "download" ? "1" : undefined,
                    },
                };
            } else {
                endpoint = `/company/employees/${employeeId}/documents/${document.id}/${action}`;
            }

            const response = await api.get(endpoint, requestConfig);
            const mimeType = response.data.type || document.mime_type || "application/octet-stream";
            const url = URL.createObjectURL(response.data);

            if (action === "view") {
                if (!isPreviewable(mimeType)) {
                    URL.revokeObjectURL(url);
                    sweetAlert.info("Preview is not available for this file type. Use Download instead.");
                    return;
                }

                setPreview({
                    url,
                    mimeType,
                    label: documentLabels[document.document_type] || document.original_name,
                });
                return;
            }

            const anchor = window.document.createElement("a");
            anchor.href = url;
            anchor.download = document.original_name || "employee-document";
            window.document.body.appendChild(anchor);
            anchor.click();
            anchor.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 30000);
        } catch (error) {
            sweetAlert.error(error.response?.status === 404
                ? "This employee document is no longer available."
                : "Unable to access this employee document.");
        } finally {
            setDocumentActionId(null);
        }
    };

    const closePreview = () => setPreview(null);

    if (loading) {
        return (
            <div className="candidates-loading">
                <Loader2 className="candidates-spinner" size={30} /> Loading employee...
            </div>
        );
    }

    if (!data) {
        return (
            <div className="applications-page">
                <div className="candidate-create-alert">Employee details are unavailable.</div>
                <button type="button" className="applications-add-button applications-add-button--secondary" onClick={() => navigateTo("/company/employees")}>
                    <ArrowLeft size={16} /> Back to Employees
                </button>
            </div>
        );
    }

    const { employee, personal_details: personalDetails, employment_details: employmentDetails } = data;
    const previousEmployments = data.previous_employments || [];
    const documents = data.documents || [];
    const loiDocuments = data.loi_documents || [];
    const applicationDocuments = data.application_documents || [];
    const allDocumentCards = [
        ...loiDocuments,
        ...applicationDocuments,
        ...documents,
    ];
    const manager = employmentDetails.reporting_manager;
    const detailsCards = [
        {
            title: "Employee Account",
            icon: ShieldCheck,
            fields: [
                { label: "Employee Code", value: employee.employee_code },
                { label: "Employee Status", value: formatStatus(employee.status) },
                { label: "Approval Status", value: employee.approval_status === "approved" ? "Approved" : "Not Approved" },
                { label: "Employee Name", value: employee.name },
                { label: "Official Email", value: employee.login_email },
                { label: "Personal Email", value: employee.personal_email },
                { label: "Mobile Number", value: employee.phone },
                { label: "Last Login", value: formatDateTime(employee.last_login_at) },
                { label: "Probation Period", value: "6 Months" },
            ],
        },
        {
            title: "Personal Details",
            icon: UserRound,
            fields: [
                { label: "Father / Mother Name", value: personalDetails.father_mother_name },
                { label: "Date of Birth", value: formatDate(personalDetails.date_of_birth) },
                { label: "Gender", value: personalDetails.gender },
                { label: "Marital Status", value: personalDetails.marital_status },
                { label: "Nationality", value: personalDetails.nationality },
                { label: "Blood Group", value: personalDetails.blood_group },
                { label: "Alternate Mobile", value: personalDetails.alternate_mobile },
                { label: "Highest Education", value: personalDetails.highest_education },
                {
                    label: "Current Address",
                    value: [personalDetails.current_address_line, personalDetails.current_city, personalDetails.current_pincode].filter(Boolean).join(", "),
                    wide: true,
                },
                {
                    label: "Permanent Address",
                    value: [personalDetails.permanent_address_line, personalDetails.permanent_city, personalDetails.permanent_pincode].filter(Boolean).join(", "),
                    wide: true,
                },
            ],
        },
        {
            title: "Employment & Reporting Details",
            icon: BriefcaseBusiness,
            fields: [
                { label: "Department", value: employmentDetails.department },
                { label: "Grade", value: employmentDetails.grade },
                { label: "Designation", value: employmentDetails.designation },
                { label: "Experience", value: formatExperience(employmentDetails.experience_years, employmentDetails.experience_months) },
                { label: "Employment Type", value: employmentDetails.employment_type },
                {
                    label: "Proposed Salary / CTC",
                    value: employmentDetails.proposed_salary !== null && employmentDetails.proposed_salary !== undefined
                        ? `${employmentDetails.currency || "INR"} ${employmentDetails.proposed_salary}`
                        : null,
                },
                { label: "Joining Date", value: formatDate(employmentDetails.joining_date) },
                { label: "Reporting Manager", value: manager?.name },
                { label: "Reporting Manager Email", value: manager?.email },
                { label: "Reporting Manager Phone", value: manager?.phone },
            ],
        },
        {
            title: "Bank & Work Details",
            icon: Banknote,
            fields: [
                { label: "UAN", value: data.bank_work_details.uan },
                { label: "ESIC Number", value: data.bank_work_details.esic_number },
                { label: "Passport Number", value: data.bank_work_details.passport_number },
                { label: "Bank Name", value: data.bank_work_details.bank_name },
                { label: "Branch", value: data.bank_work_details.bank_branch },
                { label: "Account Number", value: data.bank_work_details.account_number },
                { label: "IFSC Code", value: data.bank_work_details.ifsc_code },
            ],
        },
        {
            title: "Emergency Contact Details",
            icon: UsersRound,
            fields: [
                { label: "Name", value: data.emergency_contact_details.emergency_contact_name },
                { label: "Contact Number", value: data.emergency_contact_details.emergency_contact_number },
                { label: "Relationship", value: data.emergency_contact_details.emergency_contact_relationship },
                {
                    label: "Address",
                    value: [
                        data.emergency_contact_details.emergency_contact_address,
                        data.emergency_contact_details.emergency_contact_city,
                        data.emergency_contact_details.emergency_contact_pincode,
                    ].filter(Boolean).join(", "),
                    wide: true,
                },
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
                    <button type="button" className="applications-breadcrumb-home" onClick={() => navigateTo("/company/employees")}>Employees</button>
                    <span>/</span>
                    <span className="applications-breadcrumb-current">Employee Details</span>
                </div>
                <div className="applications-header-row">
                    <div className="applications-title-section">
                        <div className="applications-title-icon"><UserRound size={28} /></div>
                        <div>
                            <h1>{employee.name || "Employee Details"}</h1>
                            <p>{employee.employee_code || "Employee record"} · {formatStatus(employee.status)}</p>
                        </div>
                    </div>
                    <div className="employee-details-header-actions">
                        <button type="button" className="applications-add-button applications-add-button--secondary" onClick={() => navigateTo("/company/employees")}>
                            <ArrowLeft size={16} /> Back to Employees
                        </button>
                        <button type="button" className="employee-action-button" onClick={toggleActionMenu} aria-label="Employee actions">
                            <MoreVertical size={16} />
                        </button>
                    </div>
                </div>
            </div>

            {actionMenuOpen && data && (
                <div
                    ref={actionMenuRef}
                    className="employee-actions-menu employee-details-action-menu"
                    style={{
                        top: `${actionMenuPosition.top}px`,
                        left: `${actionMenuPosition.left}px`,
                    }}
                >
                    <button type="button" onClick={() => {
                        setActionMenuOpen(false);
                        navigateTo(`/company/employees/${employeeId}`);
                    }}>
                        <Eye size={14} /> View Details
                    </button>
                    <button type="button" onClick={() => {
                        setActionMenuOpen(false);
                        navigateTo(`/company/employees/${employeeId}/edit`);
                    }}>
                        <Pencil size={14} /> Edit Employee
                    </button>
                    {employee.approval_status !== "approved" && employee.employment_form_submitted_at && (
                        <button type="button" onClick={() => {
                            setActionMenuOpen(false);
                            setApprovalModal({ open: true, otpSent: false, otp: "", sending: false, verifying: false });
                        }}>
                            <ShieldCheck size={14} /> Approved Employee
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={updateEmployeeStatus}
                        disabled={
                            employee.status !== "active"
                            && !employee.employment_form_submitted_at
                        }
                        title={
                            employee.status !== "active" && !employee.employment_form_submitted_at
                                ? "Employment form must be submitted before activation"
                                : undefined
                        }
                    >
                        {employee.status === "active"
                            ? <Ban size={14} />
                            : <CheckCircle2 size={14} />}
                        {employee.status === "active" ? "Set Inactive" : "Set Active"}
                    </button>
                </div>
            )}

            <section className="employee-profile-header">
                <button
                    type="button"
                    className="employee-profile-photo"
                    onClick={() => {
                        const photoDocument = documents.find((document) => document.document_type === "photo");
                        if (photoDocument) handleDocumentAction(photoDocument, "view");
                    }}
                    disabled={!documents.some((document) => document.document_type === "photo")}
                    aria-label="View employee passport photo"
                >
                    {photoUrl ? (
                        <img src={photoUrl} alt={`${employee.name || "Employee"} passport photo`} />
                    ) : (
                        <span>
                            {photoLoading ? <Loader2 className="candidates-spinner" size={24} /> : <UserRound size={42} />}
                        </span>
                    )}
                </button>
                <div className="employee-profile-heading">
                    <div>
                        <span className="employee-profile-label">Employee Profile</span>
                        <h2>{employee.name || "Employee Details"}</h2>
                    </div>
                    <div className="employee-profile-summary">
                        <div>
                            <span>Employee Code</span>
                            <strong>{employee.employee_code || "Not assigned"}</strong>
                        </div>
                        <div>
                            <span>Employee Status</span>
                            <strong className={`candidate-status-pill candidate-status-pill--${employee.status || "unknown"}`}>
                                {formatStatus(employee.status)}
                            </strong>
                        </div>
                        <div>
                            <span>Designation</span>
                            <strong>{employmentDetails.designation || "N/A"}</strong>
                        </div>
                        <div>
                            <span>Probation Period</span>
                            <strong>6 Months</strong>
                        </div>
                        <div>
                            <span>Employee Approval</span>
                            {employee.approval_status === "approved" ? (
                                <strong className="employee-approved-badge"><ShieldCheck size={13} /> Approved</strong>
                            ) : (
                                <strong className="employee-pending-badge">Not Approved</strong>
                            )}
                        </div>
                    </div>
                </div>
            </section>

            {!employee.employment_form_submitted_at && (
                <div className="candidate-create-alert">
                    This employee has not submitted the employment details form yet.
                </div>
            )}

            <div className="candidate-detail-toolbar">
                <div>
                    <span className="candidate-detail-toolbar-label">Official Email</span>
                    <strong>{employee.login_email || "Login email not available"}</strong>
                </div>
                <div className="candidate-detail-actions">
                    <span className={`candidate-kyc-status candidate-kyc-status--${employee.employment_form_submitted_at ? "verified" : "pending"}`}>
                        <CalendarDays size={14} />
                        {employee.employment_form_submitted_at
                            ? `Submitted ${formatDateTime(employee.employment_form_submitted_at)}`
                            : "Form not submitted"}
                    </span>
                </div>
            </div>

            <main className="candidate-details-content">
                <div className="candidate-detail-grid">
                    {detailsCards.map((card) => (
                        <DetailCard key={card.title} {...card} />
                    ))}
                    {previousEmployments.map((previousEmployment, index) => (
                        <DetailCard
                            key={`${previousEmployment.company_name}-${index}`}
                            title={`Previous Employment ${index + 1}`}
                            icon={Building2}
                            fields={[
                                { label: "Company Name", value: previousEmployment.company_name },
                                { label: "Designation", value: previousEmployment.designation },
                                { label: "Start Date", value: formatDate(previousEmployment.start_date) },
                                { label: "End Date", value: formatDate(previousEmployment.end_date) },
                                { label: "Last CTC", value: previousEmployment.last_ctc },
                                { label: "Notice Period Served", value: previousEmployment.notice_period_served },
                                { label: "Reason for Leaving", value: previousEmployment.reason_for_leaving, wide: true },
                            ]}
                        />
                    ))}
                    {!previousEmployments.length && (
                        <DetailCard
                            title="Previous Employment"
                            icon={Building2}
                            fields={[{ label: "Experience", value: "No previous employment", wide: true }]}
                        />
                    )}
                </div>

                <section className="candidate-detail-section">
                        <header className="candidate-detail-section-heading">
                            <span className="candidate-detail-section-icon"><FileText size={18} /></span>
                            <div>
                                <h2>Documents</h2>
                                <p>Aadhaar, PAN, resume, bank statement, and uploaded employee documents</p>
                            </div>
                        </header>
                        {allDocumentCards.length ? (
                            <div className="employee-document-grid">
                                {allDocumentCards.map((document, index) => {
                                    const isActive = documentActionId === document.id;
                                    const canPreview = isPreviewable(document.mime_type);
                                    return (
                                        <article className="employee-document-card" key={`${document.source}-${document.document_type}-${document.id || index}`}>
                                            <div className="employee-document-card-heading">
                                                <span className="employee-document-icon"><FileText size={18} /></span>
                                                <h3>{document.document_name || documentLabels[document.document_type] || formatStatus(document.document_type)}</h3>
                                            </div>
                                            <div className="employee-document-actions">
                                                <button
                                                    type="button"
                                                    onClick={() => handleDocumentAction(document, "view")}
                                                    disabled={!canPreview || isActive}
                                                >
                                                    {isActive ? <Loader2 className="candidates-spinner" size={15} /> : <Eye size={16} />}
                                                    View
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleDocumentAction(document, "download")}
                                                    disabled={isActive}
                                                >
                                                    {isActive ? <Loader2 className="candidates-spinner" size={15} /> : <Download size={16} />}
                                                    Download
                                                </button>
                                            </div>
                                        </article>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="candidate-kyc-card">
                                <div className="candidate-kyc-field">
                                    <span>Documents</span>
                                    <strong>No documents have been submitted.</strong>
                                </div>
                            </div>
                        )}
                </section>
            </main>

            {approvalModal.open && (
                <div className="employee-approval-backdrop" role="presentation" onClick={() => setApprovalModal({ open: false, otpSent: false, otp: "", sending: false, verifying: false })}>
                    <section className="employee-approval-modal" role="dialog" aria-modal="true" onClick={(event) => event.stopPropagation()}>
                        <header>
                            <div className="employee-approval-icon"><ShieldCheck size={20} /></div>
                            <div>
                                <h2>Approve Employee</h2>
                                <p>{employee.name || "Employee"} · {employee.login_email || "No official email"}</p>
                            </div>
                            <button type="button" onClick={() => setApprovalModal({ open: false, otpSent: false, otp: "", sending: false, verifying: false })} aria-label="Close">
                                <X size={18} />
                            </button>
                        </header>
                        <div className="employee-approval-body">
                            {!approvalModal.otpSent ? (
                                <>
                                    <p>Send a 6-digit approval OTP to the employee official email.</p>
                                    <button type="button" className="employee-approval-send" onClick={sendApprovalOtp} disabled={approvalModal.sending}>
                                        {approvalModal.sending ? <Loader2 className="candidates-spinner" size={16} /> : <KeyRound size={16} />}
                                        {approvalModal.sending ? "Sending OTP..." : "Send OTP"}
                                    </button>
                                </>
                            ) : (
                                <>
                                    <label>
                                        <span>Enter 6-digit OTP</span>
                                        <input
                                            type="text"
                                            inputMode="numeric"
                                            maxLength={6}
                                            value={approvalModal.otp}
                                            onChange={(event) => setApprovalModal((current) => ({
                                                ...current,
                                                otp: event.target.value.replace(/\D/g, "").slice(0, 6),
                                            }))}
                                            placeholder="000000"
                                        />
                                    </label>
                                    <button type="button" className="employee-approval-send" onClick={verifyApprovalOtp} disabled={approvalModal.verifying}>
                                        {approvalModal.verifying ? <Loader2 className="candidates-spinner" size={16} /> : <ShieldCheck size={16} />}
                                        {approvalModal.verifying ? "Verifying..." : "Verify & Approve"}
                                    </button>
                                </>
                            )}
                        </div>
                    </section>
                </div>
            )}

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
