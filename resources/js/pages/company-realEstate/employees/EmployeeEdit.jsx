import React, { useEffect, useState } from "react";
import {
    ArrowLeft,
    Banknote,
    BriefcaseBusiness,
    Building2,
    Download,
    Eye,
    Loader2,
    Save,
    Upload,
    UserRound,
    UsersRound,
    X,
} from "lucide-react";
import api from "../../../services/api";
import sweetAlert from "../../../utils/sweetAlert";
import "../hiring-process/candidates/Candidates.css";

const getStoredCompany = () => {
    try {
        const raw = localStorage.getItem("active_company") || sessionStorage.getItem("active_company");
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
};

export default function EmployeeEdit({ navigateTo, employeeId, company }) {
    const activeCompany = company || getStoredCompany();
    const headers = activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {};
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [additionalDocuments, setAdditionalDocuments] = useState([]);
    const [existingAdditionalDocuments, setExistingAdditionalDocuments] = useState([]);
    const [preview, setPreview] = useState(null);
    const [form, setForm] = useState({
        name: "",
        phone: "",
        personal_email: "",
        official_email: "",
        status: "pending",
        employment_form_submitted_at: null,
        personal_details: {},
        employment_details: {},
        bank_work_details: {},
        emergency_contact_details: {},
        previous_employments: [],
    });

    useEffect(() => {
        let isMounted = true;

        const loadEmployee = async () => {
            setLoading(true);
            try {
                const response = await api.get(`/company/employees/${employeeId}`, {
                    params: { company_id: activeCompany?.id },
                    headers,
                });
                const data = response.data?.data;
                if (!isMounted || !data) return;

                setForm({
                    name: data.employee.name || "",
                    phone: data.employee.phone || "",
                    personal_email: data.employee.personal_email || "",
                    official_email: data.employee.login_email || "",
                    status: data.employee.status || "pending",
                    employment_form_submitted_at: data.employee.employment_form_submitted_at || null,
                    personal_details: data.personal_details || {},
                    employment_details: data.employment_details || {},
                    bank_work_details: data.bank_work_details || {},
                    emergency_contact_details: data.emergency_contact_details || {},
                    previous_employments: data.previous_employments || [],
                });
                setExistingAdditionalDocuments(
                    (data.documents || []).filter((document) =>
                        document.document_type === "additional_document"
                        || document.document_type.startsWith("additional_document")
                    )
                );
            } catch (error) {
                sweetAlert.error(error.response?.data?.message || "Unable to load employee details.");
            } finally {
                if (isMounted) setLoading(false);
            }
        };

        loadEmployee();
        return () => {
            isMounted = false;
        };
    }, [activeCompany?.id, employeeId]);

    const updateTopLevel = (field, value) => {
        setForm((current) => ({ ...current, [field]: value }));
    };

    const updateSection = (section, field, value) => {
        setForm((current) => ({
            ...current,
            [section]: {
                ...(current[section] || {}),
                [field]: value,
            },
        }));
    };

    const updatePreviousEmployment = (index, field, value) => {
        setForm((current) => ({
            ...current,
            previous_employments: current.previous_employments.map((item, itemIndex) =>
                itemIndex === index ? { ...item, [field]: value } : item
            ),
        }));
    };

    const submit = async (event) => {
        event.preventDefault();
        if (saving) return;
        setSaving(true);

        try {
            await api.patch(`/company/employees/${employeeId}`, form, {
                params: { company_id: activeCompany?.id },
                headers,
            });
            if (additionalDocuments.length) {
                const payload = new FormData();
                additionalDocuments.forEach((document) => payload.append("documents[]", document));
                await api.post(`/company/employees/${employeeId}/documents/additional`, payload, {
                    params: { company_id: activeCompany?.id },
                    headers,
                });
            }
            await sweetAlert.success("Employee details updated successfully.");
            navigateTo(`/company/employees/${employeeId}`);
        } catch (error) {
            const errors = error.response?.data?.errors;
            sweetAlert.error(errors
                ? Object.values(errors).flat().join(" ")
                : error.response?.data?.message || "Unable to update employee details.");
        } finally {
            setSaving(false);
        }
    };

    const uploadAdditionalDocument = async () => {
        if (!additionalDocuments.length) {
            sweetAlert.error("Select one or more additional documents.");
            return;
        }

        const payload = new FormData();
        additionalDocuments.forEach((document) => payload.append("documents[]", document));

        try {
            await api.post(`/company/employees/${employeeId}/documents/additional`, payload, {
                params: { company_id: activeCompany?.id },
                headers,
            });
            await sweetAlert.success("Additional document uploaded successfully.");
            setAdditionalDocuments([]);
            const response = await api.get(`/company/employees/${employeeId}`, {
                params: { company_id: activeCompany?.id },
                headers,
            });
            setExistingAdditionalDocuments(
                (response.data?.data?.documents || []).filter((document) =>
                    document.document_type === "additional_document"
                    || document.document_type.startsWith("additional_document")
                )
            );
        } catch (error) {
            sweetAlert.error(error.response?.data?.message || "Unable to upload additional document.");
        }
    };

    const removeExistingAdditionalDocument = async (document) => {
        const confirmed = window.confirm(`Remove ${document.original_name || "this document"}?`);
        if (!confirmed) return;

        try {
            await api.delete(`/company/employees/${employeeId}/documents/${document.id}`, {
                params: { company_id: activeCompany?.id },
                headers,
            });
            setExistingAdditionalDocuments((current) =>
                current.filter((item) => item.id !== document.id)
            );
            await sweetAlert.success("Document removed successfully.");
        } catch (error) {
            sweetAlert.error(error.response?.data?.message || "Unable to remove document.");
        }
    };

    const previewSelectedDocument = (document) => {
        if (!["application/pdf", "image/jpeg", "image/png"].includes(document.type)) {
            sweetAlert.info("Preview is available for PDF and image files. Use Download for this file.");
            return;
        }
        const url = URL.createObjectURL(document);
        setPreview({
            url,
            mimeType: document.type,
            label: document.name,
            revokeOnClose: true,
        });
    };

    const downloadSelectedDocument = (document) => {
        const url = URL.createObjectURL(document);
        const anchor = window.document.createElement("a");
        anchor.href = url;
        anchor.download = document.name;
        window.document.body.appendChild(anchor);
        anchor.click();
        anchor.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 30000);
    };

    const openExistingDocument = async (document, action) => {
        try {
            const response = await api.get(
                `/company/employees/${employeeId}/documents/${document.id}/${action}`,
                {
                    params: { company_id: activeCompany?.id },
                    headers,
                    responseType: "blob",
                }
            );
            const mimeType = response.data.type || document.mime_type || "application/octet-stream";
            const url = URL.createObjectURL(response.data);

            if (action === "view") {
                if (!["application/pdf", "image/jpeg", "image/png"].includes(mimeType)) {
                    URL.revokeObjectURL(url);
                    sweetAlert.info("Preview is available for PDF and image files. Use Download for this file.");
                    return;
                }
                setPreview({
                    url,
                    mimeType,
                    label: document.original_name || "Additional Document",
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
            sweetAlert.error(error.response?.data?.message || "Unable to open document.");
        }
    };

    const closePreview = () => {
        URL.revokeObjectURL(preview?.url);
        setPreview(null);
    };

    if (loading) {
        return (
            <div className="candidates-loading">
                <Loader2 className="candidates-spinner" size={30} /> Loading employee edit form...
            </div>
        );
    }

    return (
        <div className="applications-page candidate-details-page">
            <div className="applications-page-header">
                <div className="applications-breadcrumb">
                    <button type="button" onClick={() => navigateTo("/company/dashboard")} className="applications-breadcrumb-home">
                        <Building2 size={15} />
                    </button>
                    <span>/</span>
                    <button type="button" className="applications-breadcrumb-home" onClick={() => navigateTo("/company/employees")}>Employees</button>
                    <span>/</span>
                    <span className="applications-breadcrumb-current">Edit Employee</span>
                </div>
                <div className="applications-header-row">
                    <div className="applications-title-section">
                        <div className="applications-title-icon"><UserRound size={28} /></div>
                        <div>
                            <h1>Edit Employee</h1>
                            <p>Update employee information and submitted documents.</p>
                        </div>
                    </div>
                    <button type="button" className="applications-add-button applications-add-button--secondary" onClick={() => navigateTo(`/company/employees/${employeeId}`)}>
                        <ArrowLeft size={16} /> Back to Details
                    </button>
                </div>
            </div>

            <form className="candidate-details-content" onSubmit={submit}>
                <section className="candidate-detail-section">
                    <header className="candidate-detail-section-heading">
                        <span className="candidate-detail-section-icon"><UserRound size={18} /></span>
                        <h2>Employee Account</h2>
                    </header>
                    <div className="employee-edit-grid">
                        <label><span>Employee Name</span><input value={form.name} onChange={(event) => updateTopLevel("name", event.target.value)} required /></label>
                        <label><span>Personal Email</span><input type="email" value={form.personal_email} onChange={(event) => updateTopLevel("personal_email", event.target.value)} /></label>
                        <label><span>Official Email</span><input type="email" value={form.official_email} onChange={(event) => updateTopLevel("official_email", event.target.value)} /></label>
                        <label><span>Mobile Number</span><input value={form.phone} onChange={(event) => updateTopLevel("phone", event.target.value)} /></label>
                        <label>
                            <span>Employee Status</span>
                            <select value={form.status} onChange={(event) => updateTopLevel("status", event.target.value)}>
                                <option value="pending">Pending</option>
                                <option value="in_progress">In Progress</option>
                                <option value="active" disabled={!form.employment_form_submitted_at}>Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </label>
                        <label><span>Probation Period</span><input value="6 Months" disabled /></label>
                    </div>
                </section>

                <section className="candidate-detail-section">
                    <header className="candidate-detail-section-heading">
                        <span className="candidate-detail-section-icon"><UserRound size={18} /></span>
                        <h2>Personal Details</h2>
                    </header>
                    <div className="employee-edit-grid">
                        {[
                            ["father_mother_name", "Father / Mother Name"],
                            ["date_of_birth", "Date of Birth", "date"],
                            ["gender", "Gender"],
                            ["marital_status", "Marital Status"],
                            ["nationality", "Nationality"],
                            ["blood_group", "Blood Group"],
                            ["alternate_mobile", "Alternate Mobile"],
                            ["highest_education", "Highest Education"],
                            ["current_address_line", "Current Address"],
                            ["current_city", "Current City"],
                            ["current_pincode", "Current Pincode"],
                            ["permanent_address_line", "Permanent Address"],
                            ["permanent_city", "Permanent City"],
                            ["permanent_pincode", "Permanent Pincode"],
                        ].map(([field, label, type]) => (
                            <label key={field}>
                                <span>{label}</span>
                                <input
                                    type={type || "text"}
                                    value={form.personal_details[field] || ""}
                                    onChange={(event) => updateSection("personal_details", field, event.target.value)}
                                />
                            </label>
                        ))}
                    </div>
                </section>

                <section className="candidate-detail-section">
                    <header className="candidate-detail-section-heading">
                        <span className="candidate-detail-section-icon"><BriefcaseBusiness size={18} /></span>
                        <h2>Employment Details</h2>
                    </header>
                    <div className="employee-edit-grid">
                        <label><span>Joining Date</span><input type="date" value={form.employment_details.joining_date || ""} onChange={(event) => updateSection("employment_details", "joining_date", event.target.value)} /></label>
                        <label><span>Employment Type</span><input value={form.employment_details.employment_type || ""} onChange={(event) => updateSection("employment_details", "employment_type", event.target.value)} /></label>
                        <label><span>Experience (Years)</span><input type="number" min="0" value={form.employment_details.experience_years ?? ""} onChange={(event) => updateSection("employment_details", "experience_years", event.target.value)} /></label>
                        <label><span>Experience (Months)</span><input type="number" min="0" max="11" value={form.employment_details.experience_months ?? ""} onChange={(event) => updateSection("employment_details", "experience_months", event.target.value)} /></label>
                        <label><span>Proposed Salary / CTC</span><input type="number" min="0" value={form.employment_details.proposed_salary ?? ""} onChange={(event) => updateSection("employment_details", "proposed_salary", event.target.value)} /></label>
                        <label><span>Department</span><input value={form.employment_details.department || ""} disabled /></label>
                        <label><span>Grade</span><input value={form.employment_details.grade || ""} disabled /></label>
                        <label><span>Designation</span><input value={form.employment_details.designation || ""} disabled /></label>
                    </div>
                </section>

                <section className="candidate-detail-section">
                    <header className="candidate-detail-section-heading">
                        <span className="candidate-detail-section-icon"><Banknote size={18} /></span>
                        <h2>Bank & Work Details</h2>
                    </header>
                    <div className="employee-edit-grid">
                        {[
                            ["uan", "UAN"],
                            ["esic_number", "ESIC Number"],
                            ["passport_number", "Passport Number"],
                            ["bank_name", "Bank Name"],
                            ["bank_branch", "Branch"],
                            ["account_number", "Account Number"],
                            ["ifsc_code", "IFSC Code"],
                        ].map(([field, label]) => (
                            <label key={field}>
                                <span>{label}</span>
                                <input value={form.bank_work_details[field] || ""} onChange={(event) => updateSection("bank_work_details", field, event.target.value)} />
                            </label>
                        ))}
                    </div>
                </section>

                <section className="candidate-detail-section">
                    <header className="candidate-detail-section-heading">
                        <span className="candidate-detail-section-icon"><UsersRound size={18} /></span>
                        <h2>Emergency Contact</h2>
                    </header>
                    <div className="employee-edit-grid">
                        {[
                            ["emergency_contact_name", "Name"],
                            ["emergency_contact_number", "Contact Number"],
                            ["emergency_contact_relationship", "Relationship"],
                            ["emergency_contact_address", "Address"],
                            ["emergency_contact_city", "City"],
                            ["emergency_contact_pincode", "Pincode"],
                        ].map(([field, label]) => (
                            <label key={field}>
                                <span>{label}</span>
                                <input value={form.emergency_contact_details[field] || ""} onChange={(event) => updateSection("emergency_contact_details", field, event.target.value)} />
                            </label>
                        ))}
                    </div>
                </section>

                <section className="candidate-detail-section">
                    <header className="candidate-detail-section-heading">
                        <span className="candidate-detail-section-icon"><BriefcaseBusiness size={18} /></span>
                        <h2>Previous Employment</h2>
                    </header>
                    <div className="employee-edit-previous-list">
                        {form.previous_employments.map((item, index) => (
                            <div className="employee-edit-previous-card" key={index}>
                                <h3>Previous Employment {index + 1}</h3>
                                <div className="employee-edit-grid">
                                    {[
                                        ["company_name", "Company Name"],
                                        ["designation", "Designation"],
                                        ["start_date", "Start Date", "date"],
                                        ["end_date", "End Date", "date"],
                                        ["last_ctc", "Last CTC"],
                                        ["notice_period_served", "Notice Period Served"],
                                        ["reason_for_leaving", "Reason for Leaving"],
                                    ].map(([field, label, type]) => (
                                        <label key={field}>
                                            <span>{label}</span>
                                            <input
                                                type={type || "text"}
                                                value={item[field] || ""}
                                                onChange={(event) => updatePreviousEmployment(index, field, event.target.value)}
                                            />
                                        </label>
                                    ))}
                                </div>
                                <button
                                    type="button"
                                    className="employee-edit-remove"
                                    onClick={() => setForm((current) => ({
                                        ...current,
                                        previous_employments: current.previous_employments.filter((_, itemIndex) => itemIndex !== index),
                                    }))}
                                >
                                    Remove
                                </button>
                            </div>
                        ))}
                        {!form.previous_employments.length && (
                            <p className="employee-edit-empty">No previous employment is recorded.</p>
                        )}
                        <button
                            type="button"
                            className="applications-add-button applications-add-button--secondary"
                            onClick={() => setForm((current) => ({
                                ...current,
                                previous_employments: [
                                    ...current.previous_employments,
                                    {
                                        company_name: "",
                                        designation: "",
                                        start_date: "",
                                        end_date: "",
                                        last_ctc: "",
                                        notice_period_served: "",
                                        reason_for_leaving: "",
                                    },
                                ],
                            }))}
                        >
                            + Add Previous Employment
                        </button>
                    </div>
                </section>

                <section className="candidate-detail-section">
                    <header className="candidate-detail-section-heading">
                        <span className="candidate-detail-section-icon"><Upload size={18} /></span>
                        <h2>Additional Document</h2>
                    </header>
                    <div className="employee-edit-upload">
                        <input
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                            multiple
                            onChange={(event) => setAdditionalDocuments(Array.from(event.target.files || []))}
                        />
                        <button type="button" className="employee-edit-upload-button" onClick={uploadAdditionalDocument}>
                            <Upload size={16} /> Upload / Replace
                        </button>
                    </div>
                    {additionalDocuments.length > 0 && (
                        <div className="employee-edit-upload-list">
                            {additionalDocuments.map((document, index) => (
                                <div className="employee-edit-upload-item" key={`${document.name}-${index}`}>
                                    <span>{document.name}</span>
                                    <div className="employee-edit-upload-actions">
                                        <button type="button" onClick={() => previewSelectedDocument(document)} aria-label={`Preview ${document.name}`}>
                                            <Eye size={14} />
                                        </button>
                                        <button type="button" onClick={() => downloadSelectedDocument(document)} aria-label={`Download ${document.name}`}>
                                            <Download size={14} />
                                        </button>
                                        <button
                                            type="button"
                                            className="employee-edit-upload-remove"
                                            onClick={() => setAdditionalDocuments((current) => current.filter((_, documentIndex) => documentIndex !== index))}
                                            aria-label={`Remove ${document.name}`}
                                        >
                                            <X size={15} />
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                    {existingAdditionalDocuments.length > 0 && (
                        <div className="employee-edit-upload-list">
                            {existingAdditionalDocuments.map((document) => (
                                <div className="employee-edit-upload-item" key={document.id}>
                                    <span>{document.original_name || "Additional Document"}</span>
                                    <div className="employee-edit-upload-actions">
                                        <button type="button" onClick={() => openExistingDocument(document, "view")} aria-label={`Preview ${document.original_name || "document"}`}>
                                            <Eye size={14} />
                                        </button>
                                        <button type="button" onClick={() => openExistingDocument(document, "download")} aria-label={`Download ${document.original_name || "document"}`}>
                                            <Download size={14} />
                                        </button>
                                        <button
                                            type="button"
                                            className="employee-edit-upload-remove"
                                            onClick={() => removeExistingAdditionalDocument(document)}
                                            aria-label={`Remove ${document.original_name || "document"}`}
                                        >
                                            <X size={15} />
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                <div className="employee-edit-actions">
                    <button type="submit" className="candidate-create-submit" disabled={saving}>
                        {saving ? <Loader2 className="candidates-spinner" size={17} /> : <Save size={17} />}
                        {saving ? "Saving..." : "Save Employee"}
                    </button>
                    <button type="button" className="candidate-create-cancel" onClick={() => navigateTo(`/company/employees/${employeeId}`)}>Cancel</button>
                </div>
            </form>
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
                            <div><Eye size={17} /><strong>{preview.label}</strong></div>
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
