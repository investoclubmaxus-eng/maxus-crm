import React, { useEffect, useState } from "react";
import {
    ArrowLeft,
    Building2,
    CheckCircle2,
    Download,
    Eye,
    EyeOff,
    Loader2,
    Save,
    ShieldCheck,
    UserCheck,
} from "lucide-react";
import api from "../../../../services/api";
import sweetAlert from "../../../../utils/sweetAlert";
import "../applications/Applications.css";
import "./Candidates.css";

const getStoredCompany = () => {
    try {
        const raw = localStorage.getItem("active_company") || sessionStorage.getItem("active_company");
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
};

const formatCurrency = (value, currency = "INR") => {
    if (value === null || value === undefined || value === "") return "N/A";
    return `${currency === "INR" ? "₹" : ""}${Number(value).toLocaleString("en-IN", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })} ${currency || "INR"}`;
};

const getApiErrorMessage = (error, fallback) => {
    if (error?.response?.status >= 500) return fallback;

    const message = error?.response?.data?.message;
    return typeof message === "string" ? message : fallback;
};

const DEFAULT_TEMPORARY_PASSWORD = "12345678";

export default function CreateCandidate({ navigateTo, offerLetterId, candidateId, company }) {
    const isEditing = Boolean(candidateId);
    const activeCompany = company || getStoredCompany();
    const headers = activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {};
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [showPassword, setShowPassword] = useState(false);
    const [activeSection, setActiveSection] = useState("personal");
    const [form, setForm] = useState({
        offer_letter_id: offerLetterId,
        email: "",
        phone: "",
        address: "",
        experience_years: 0,
        experience_months: 0,
        department_id: "",
        designation_id: "",
        grade_id: "",
        employment_type: "",
        joining_date: "",
        reporting_manager_id: "",
        login_email: "",
        password: "",
    });

    useEffect(() => {
        const load = async () => {
            try {
                const response = await api.get(
                    isEditing ? `/company/candidates/${candidateId}` : `/company/candidates/offers/${offerLetterId}/create`,
                    {
                        params: {
                            company_id: activeCompany?.id,
                            ...(isEditing ? { edit: 1 } : {}),
                        },
                        headers,
                    }
                );
                let context = response.data.data;
                let candidate = null;
                if (isEditing) {
                    candidate = context.candidate;
                    context = {
                        ...candidate,
                        department: context.application?.department?.name,
                        designation: context.application?.designation?.name,
                        offer_letter: {
                            id: context.offer?.id,
                            reference: context.offer?.reference,
                            has_pdf: context.offer_has_pdf,
                        },
                        grades: context.grade
                            ? [context.grade]
                            : candidate.grade_id
                                ? [{ id: candidate.grade_id, grade_name: "Current grade" }]
                                : [],
                        reporting_managers: context.reporting_managers || [],
                        login_conflict: null,
                    };
                }
                setData(context);
                const generatedPassword = DEFAULT_TEMPORARY_PASSWORD;
                setForm((previous) => ({
                    ...previous,
                    offer_letter_id: isEditing ? candidate.offer_letter_id : offerLetterId,
                    email: context.email || "",
                    phone: context.phone || "",
                    address: context.address || "",
                    experience_years: context.experience_years || 0,
                    experience_months: context.experience_months || 0,
                    department_id: context.department_id || "",
                    designation_id: context.designation_id || "",
                    grade_id: context.grade_id || "",
                    employment_type: context.employment_type || "",
                    joining_date: isEditing ? candidate.joining_date || "" : context.joining_date_min,
                    reporting_manager_id: isEditing ? candidate.reporting_manager_id || "" : "",
                    login_email: isEditing
                        ? candidate.suggested_login_email || candidate.login_email || ""
                        : context.suggested_login_email || "",
                    password: generatedPassword,
                }));
            } catch (error) {
                sweetAlert.error(getApiErrorMessage(
                    error,
                    `Unable to open Candidate ${isEditing ? "editing" : "creation"}.`
                ));
            } finally {
                setLoading(false);
            }
        };
        load();
    }, [activeCompany?.id, candidateId, isEditing, offerLetterId]);

    const update = (field, value) => setForm((previous) => ({ ...previous, [field]: value }));
    const openOffer = async (action) => {
        const offerWindow = action === "view" ? window.open("", "_blank") : null;
        if (action === "view" && !offerWindow) {
            sweetAlert.error("Allow pop-ups to view the offer letter.");
            return;
        }

        try {
            const endpoint = isEditing
                ? `/company/candidates/${candidateId}/offer-letter/${action}`
                : `/company/candidates/offers/${offerLetterId}/offer-letter/${action}`;
            const response = await api.get(endpoint, {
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
                link.download = `offer-letter-${data.offer_letter.reference}.pdf`;
                document.body.appendChild(link);
                link.click();
                link.remove();
            }

            window.setTimeout(() => URL.revokeObjectURL(url), 30000);
        } catch (error) {
            offerWindow?.close();
            sweetAlert.error(getApiErrorMessage(error, "Unable to access the offer letter."));
        }
    };

    const submit = async (event) => {
        event.preventDefault();
        if (submitting) return;
        setSubmitting(true);
        try {
            const response = isEditing
                ? await api.patch(`/company/candidates/${candidateId}`, {
                    reporting_manager_id: form.reporting_manager_id,
                    ...(form.password ? {
                        password: form.password,
                    } : {}),
                }, {
                    params: { company_id: activeCompany?.id },
                    headers,
                })
                : await api.post("/company/candidates", form, {
                    params: { company_id: activeCompany?.id },
                    headers,
                });
            await sweetAlert.success(response.data.message || `Candidate ${isEditing ? "updated" : "created"} successfully.`);
            navigateTo(`/company/candidates/${isEditing ? candidateId : response.data.data.id}`);
        } catch (error) {
            const errors = error.response?.data?.errors;
            sweetAlert.error(errors
                ? Object.values(errors).flat().join(" ")
                : getApiErrorMessage(error, `Unable to ${isEditing ? "update" : "create"} Candidate.`));
        } finally {
            setSubmitting(false);
        }
    };

    if (loading) {
        return (
            <div className="candidate-create-loading">
                <Loader2 className="candidates-spinner" size={32} />
                <span>Loading Candidate {isEditing ? "edit" : "creation"} form...</span>
            </div>
        );
    }

    if (!data) return null;

    const selectedReportingManager = data.reporting_managers.find(
        (manager) => String(manager.id) === String(form.reporting_manager_id)
    );
    const showReportingManagerGrade =
        selectedReportingManager
        && !["Admin", "Super Admin"].includes(selectedReportingManager.designation)
        && selectedReportingManager.grade;

    return (
        <div className="applications-page candidate-create-page">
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
                    <span className="applications-breadcrumb-current">{isEditing ? "Edit Candidate" : "Create Candidate"}</span>
                </div>
                <div className="applications-header-row">
                    <div className="applications-title-section">
                        <div className="applications-title-icon"><UserCheck size={28} /></div>
                        <div>
                            <h1>{isEditing ? "Edit Candidate" : "Create Candidate"}</h1>
                            <p>{isEditing ? "Update the reporting manager and employee login account." : "Complete the approved candidate profile and joining details."}</p>
                        </div>
                    </div>
                    <button type="button" className="applications-add-button applications-add-button--secondary" onClick={() => navigateTo("/company/candidates")}>
                        <ArrowLeft size={16} /> Back to Candidates
                    </button>
                </div>
            </div>

            {data.login_conflict && (
                <div className="candidate-create-alert"><ShieldCheck size={18} /><span>{data.login_conflict}</span></div>
            )}

            <nav className="candidate-create-tabs" aria-label="Candidate form sections">
                <button type="button" className={activeSection === "personal" ? "active" : ""} aria-current={activeSection === "personal" ? "page" : undefined} onClick={() => setActiveSection("personal")}><UserCheck size={15} /> Personal Details</button>
                <button type="button" className={activeSection === "employment" ? "active" : ""} aria-current={activeSection === "employment" ? "page" : undefined} onClick={() => setActiveSection("employment")}><Building2 size={15} /> Employment Details</button>
                <button type="button" className={activeSection === "joining" ? "active" : ""} aria-current={activeSection === "joining" ? "page" : undefined} onClick={() => setActiveSection("joining")}><CheckCircle2 size={15} /> Joining &amp; Reporting Details</button>
                <button type="button" className={activeSection === "login" ? "active" : ""} aria-current={activeSection === "login" ? "page" : undefined} onClick={() => setActiveSection("login")}><ShieldCheck size={15} /> Employee Login Account</button>
                <span className="candidate-create-step">
                    Step {activeSection === "personal" ? "1" : activeSection === "employment" ? "2" : activeSection === "joining" ? "3" : "4"} of 4
                </span>
            </nav>

            <form className={`candidate-create-layout ${activeSection === "login" ? "candidate-create-layout--login" : ""}`} onSubmit={submit}>
                <div className="candidate-create-main">
                    {activeSection === "personal" && (
                    <section id="candidate-personal-details" className="candidate-create-card">
                        <div className="candidate-create-card-header">
                            <div className="candidate-create-card-icon"><UserCheck size={18} /></div>
                            <div><h2>Personal Details</h2><p>Verified candidate identity details</p></div>
                            <span className="candidate-create-verification"><CheckCircle2 size={14} /> Verified Identity Profile</span>
                        </div>
                        <div className="candidate-create-grid">
                            <label>
                                <span>Candidate Name <b>Verified Aadhaar</b></span>
                                <input value={data.candidate_name || ""} readOnly disabled className="candidate-field-readonly" />
                            </label>
                            <label>
                                <span>Email Address</span>
                                <input type="email" value={form.email} readOnly disabled required className="candidate-field-readonly" />
                            </label>
                            <label>
                                <span>Mobile Number</span>
                                <input value={form.phone} readOnly disabled required className="candidate-field-readonly" />
                            </label>
                            <label>
                                <span>Aadhaar Number</span>
                                <input value={data.aadhaar_last_four ? `XXXX XXXX ${data.aadhaar_last_four}` : "N/A"} readOnly disabled className="candidate-field-readonly" />
                            </label>
                            <label>
                                <span>PAN Number</span>
                                <input value={data.pan_number || "N/A"} readOnly disabled className="candidate-field-readonly" />
                            </label>
                        </div>
                    </section>
                    )}

                    {activeSection === "employment" && (
                    <section id="candidate-employment-details" className="candidate-create-card">
                        <div className="candidate-create-card-header">
                            <div className="candidate-create-card-icon candidate-create-card-icon--green"><Building2 size={18} /></div>
                            <div><h2>Employment Details</h2><p>Details from the approved offer and job application</p></div>
                        </div>
                        <div className="candidate-create-grid">
                            <label><span>Department</span><input value={data.department || "N/A"} readOnly disabled className="candidate-field-readonly" /></label>
                            <label>
                                <span>Grade</span>
                                <select value={form.grade_id} disabled className="candidate-field-readonly">
                                    <option value="">Select Grade</option>
                                    {data.grades.map((grade) => <option key={grade.id} value={grade.id}>{grade.grade_name}</option>)}
                                </select>
                            </label>
                            <label><span>Designation</span><input value={data.designation || "N/A"} readOnly disabled className="candidate-field-readonly" /></label>
                            <label><span>Employment Type</span><input value={form.employment_type || "N/A"} readOnly disabled className="candidate-field-readonly" /></label>
                            <label><span>Proposed Salary / CTC</span><input value={formatCurrency(data.proposed_salary, data.currency)} readOnly disabled className="candidate-field-readonly" /></label>
                            <label>
                                <span>Offer Letter</span>
                                <input value={data.offer_letter.reference} readOnly disabled className="candidate-field-readonly" />
                                <div className="candidate-offer-actions">
                                    <button type="button" onClick={() => openOffer("view")} disabled={!data.offer_letter.has_pdf}>
                                        <Eye size={14} /> View
                                    </button>
                                    <button type="button" onClick={() => openOffer("download")} disabled={!data.offer_letter.has_pdf}>
                                        <Download size={14} /> Download
                                    </button>
                                </div>
                            </label>
                        </div>
                    </section>
                    )}

                    {activeSection === "joining" && (
                    <section id="candidate-joining-details" className="candidate-create-card">
                        <div className="candidate-create-card-header">
                            <div className="candidate-create-card-icon candidate-create-card-icon--amber"><CheckCircle2 size={18} /></div>
                            <div><h2>Joining & Reporting Details</h2><p>Set onboarding dates and reporting authority</p></div>
                        </div>
                        <div className="candidate-create-grid">
                            <label>
                                <span>Reporting Manager</span>
                                <select value={form.reporting_manager_id} onChange={(event) => update("reporting_manager_id", event.target.value)} required>
                                    <option value="">Select Reporting Manager</option>
                                    {data.reporting_managers.map((manager) => (
                                        <option key={manager.id} value={manager.id}>
                                            {manager.name} — {manager.designation}{manager.department ? ` — ${manager.department}` : ""}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            {showReportingManagerGrade && (
                                <label>
                                    <span>Reporting Manager Grade</span>
                                    <input value={selectedReportingManager.grade.grade_name || selectedReportingManager.grade.name || "N/A"} readOnly className="candidate-field-readonly" />
                                </label>
                            )}
                            <label>
                                <span>Reporting Manager Email</span>
                                <input value={selectedReportingManager?.email || ""} readOnly className="candidate-field-readonly" />
                            </label>
                        </div>
                    </section>
                    )}
                </div>

                {activeSection === "login" && (
                <aside className="candidate-create-side">
                    <section id="candidate-login-account" className="candidate-create-card candidate-login-card">
                        <div className="candidate-create-card-header">
                            <div className="candidate-create-card-icon candidate-create-card-icon--purple"><ShieldCheck size={18} /></div>
                            <div><h2>Employee Login Account</h2><p>Credentials are stored in this company’s tenant database. Pending employees can sign in to a limited self-service portal.</p></div>
                        </div>
                        <div className="candidate-login-fields">
                            <label><span>Login Email</span><input type="email" value={form.login_email} readOnly className="candidate-field-readonly" placeholder="Generated from candidate name" required /></label>
                            <label>
                                <span>Temporary Password{isEditing ? " (saved on update)" : ""}</span>
                                <div className="candidate-password-field">
                                    <input type={showPassword ? "text" : "password"} value={form.password} readOnly className="candidate-field-readonly" minLength={8} maxLength={8} inputMode="numeric" autoComplete="new-password" required />
                                    <button type="button" onClick={() => setShowPassword((visible) => !visible)}>{showPassword ? <EyeOff size={16} /> : <Eye size={16} />}</button>
                                </div>
                                <small>{isEditing ? "The current password will be replaced with the default temporary password." : "The default temporary password is 12345678. The employee must change it at first sign-in."}</small>
                            </label>
                        </div>
                        <div className="candidate-login-actions">
                            <button
                                type="submit"
                                className="candidate-create-submit"
                                disabled={submitting}
                            >
                                {submitting ? <Loader2 className="candidates-spinner" size={17} /> : <Save size={17} />}
                                {submitting
                                    ? `${isEditing ? "Updating" : "Creating"} Candidate...`
                                    : `${isEditing ? "Update" : "Create"} Candidate`}
                            </button>
                            <button type="button" className="candidate-create-cancel" onClick={() => navigateTo(isEditing ? `/company/candidates/${candidateId}` : "/company/candidates")}>Cancel</button>
                        </div>
                    </section>
                </aside>
                )}
            </form>
        </div>
    );
}
