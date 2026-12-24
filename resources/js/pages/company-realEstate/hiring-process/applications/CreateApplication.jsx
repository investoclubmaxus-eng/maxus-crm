import React, { useEffect, useRef, useState } from "react";
import {
    ArrowLeft,
    Award,
    Briefcase,
    Building2,
    Calendar,
    Check,
    ChevronDown,
    Clock,
    DollarSign,
    FileText,
    FolderTree,
    GitBranch,
    GraduationCap,
    Link as LinkIcon,
    Loader2,
    Lock,
    Mail,
    MapPin,
    Phone,
    Plus,
    Save,
    Tag,
    Upload,
    User,
    UserCheck,
    Users,
    Download, 
    ExternalLink, 
} from "lucide-react";


import api from "../../../../services/api";
import sweetAlert from "../../../../utils/sweetAlert";
import "./CreateApplication.css";

const INITIAL_FORM = {
    application_code: "",
    first_name: "",
    last_name: "",
    email: "",
    phone: "",
    alternate_phone: "",
    date_of_birth: "",
    gender: "",
    current_location: "",
    highest_qualification: "",
    total_experience_years: "",
    current_ctc: "",
    expected_ctc: "",
    department_id: "",
    designation_id: "",
    branch_id: "",
    resume_path: "",
    additional_document_path: "",
    application_status: "submitted",
    current_stage: "screening",
    screening_remarks: "",
    rejection_reason: "",
};

export default function CreateApplication({
    navigateTo,
    applicationId,
    mode = "create",
    company,
}) {
    const isEditing = mode === "edit" && Boolean(applicationId);

    // Resolve active company from props or storage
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

    const [form, setForm] = useState(INITIAL_FORM);
    const [resumeFile, setResumeFile] = useState(null);
    const [additionalFile, setAdditionalFile] = useState(null);
    const [resumeDocName, setResumeDocName] = useState("");
    const [additionalDocName, setAdditionalDocName] = useState("");
    const [departments, setDepartments] = useState([]);
    const [designations, setDesignations] = useState([]);
    const [branches, setBranches] = useState([]);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(isEditing);

    // Load departments, designations, branches
    useEffect(() => {
        let isMounted = true;

        const loadMetadata = async () => {
            try {
                const headers = getCompanyHeaders();

                const [deptRes, desigRes, branchRes] = await Promise.allSettled([
                    api.get("/company/departments", { params: { per_page: 200 }, headers }),
                    api.get("/company/designations", { params: { per_page: 200 }, headers }),
                    api.get("/company/branches", { params: { per_page: 200 }, headers }),
                ]);

                if (isMounted) {
                    if (deptRes.status === "fulfilled" && deptRes.value.data?.success) {
                        setDepartments(deptRes.value.data.data || []);
                    }
                    if (desigRes.status === "fulfilled" && desigRes.value.data?.success) {
                        setDesignations(desigRes.value.data.data || []);
                    }
                    if (branchRes.status === "fulfilled" && branchRes.value.data?.success) {
                        setBranches(branchRes.value.data.data || []);
                    }
                }
            } catch (err) {
                console.warn("Unable to load metadata for application form:", err);
            }
        };

        loadMetadata();

        return () => {
            isMounted = false;
        };
    }, [activeCompany?.id]);

    // Load initial code or existing application
    useEffect(() => {
        let isMounted = true;

        if (isEditing) {
            const loadApplication = async () => {
                setIsLoading(true);
                try {
                    const response = await api.get(
                        `/company/hiring-process/applications-show/${applicationId}`,
                        { headers: getCompanyHeaders() }
                    );

                    const app = response.data?.data;
                    if (isMounted && app) {
                        const resumeDoc = (app.documents || []).find((d) => d.document_type === "resume");
                        const additionalDoc = (app.documents || []).find((d) => d.document_type === "additional");

                        const resumeUrl = app.resume_path || resumeDoc?.file_path || "";
                        const additionalUrl = app.additional_document_path || additionalDoc?.file_path || "";

                        setResumeDocName(app.resume_document_name || resumeDoc?.original_name || "");
                        setAdditionalDocName(app.additional_document_name || additionalDoc?.original_name || "");

                        let resolvedDeptId = app.department_id ? String(app.department_id) : (app.department?.id ? String(app.department.id) : "");
                        const resolvedDesigId = app.designation_id ? String(app.designation_id) : (app.designation?.id ? String(app.designation.id) : "");
                        const resolvedBranchId = app.branch_id ? String(app.branch_id) : (app.branch?.id ? String(app.branch.id) : "");

                        // Auto-infer department if not directly attached to application but present on designation
                        if (!resolvedDeptId && app.designation?.department_id) {
                            resolvedDeptId = String(app.designation.department_id);
                        }

                        // Pre-populate dropdown metadata if missing from API results
                        if (app.department && app.department.id) {
                            setDepartments((prev) => {
                                if (!prev.some((d) => String(d.id) === String(app.department.id))) {
                                    return [app.department, ...prev];
                                }
                                return prev;
                            });
                        }
                        if (app.designation && app.designation.id) {
                            setDesignations((prev) => {
                                if (!prev.some((d) => String(d.id) === String(app.designation.id))) {
                                    return [app.designation, ...prev];
                                }
                                return prev;
                            });
                        }
                        if (app.branch && app.branch.id) {
                            setBranches((prev) => {
                                if (!prev.some((b) => String(b.id) === String(app.branch.id))) {
                                    return [app.branch, ...prev];
                                }
                                return prev;
                            });
                        }

                        setForm({
                            application_code: app.application_code || "",
                            first_name: app.first_name || "",
                            last_name: app.last_name || "",
                            email: app.email || "",
                            phone: app.phone || "",
                            alternate_phone: app.alternate_phone || "",
                            date_of_birth: app.date_of_birth || "",
                            gender: app.gender || "",
                            current_location: app.current_location || "",
                            highest_qualification: app.highest_qualification || "",
                            total_experience_years: app.total_experience_years !== null && app.total_experience_years !== undefined ? String(app.total_experience_years) : "",
                            current_ctc: app.current_ctc !== null && app.current_ctc !== undefined ? String(app.current_ctc) : "",
                            expected_ctc: app.expected_ctc !== null && app.expected_ctc !== undefined ? String(app.expected_ctc) : "",
                            department_id: resolvedDeptId,
                            designation_id: resolvedDesigId,
                            branch_id: resolvedBranchId,
                            resume_path: resumeUrl,
                            additional_document_path: additionalUrl,
                            application_status: app.application_status || "submitted",
                            current_stage: app.current_stage || "screening",
                            screening_remarks: app.screening_remarks || "",
                            rejection_reason: app.rejection_reason || "",
                        });
                    }
                } catch (error) {
                    console.error("Load application error:", error);
                    sweetAlert.error("Failed to load application details.");
                } finally {
                    if (isMounted) setIsLoading(false);
                }
            };

            loadApplication();
        } else {
            // Fetch next auto-generated application code
            const fetchNextCode = async () => {
                try {
                    const response = await api.get(
                        "/company/hiring-process/applications/next-code",
                        { headers: getCompanyHeaders() }
                    );
                    if (isMounted && response.data?.code) {
                        setForm((prev) => ({
                            ...prev,
                            application_code: response.data.code,
                        }));
                    }
                } catch (error) {
                    console.warn("Unable to fetch next application code:", error);
                    if (isMounted) {
                        const year = new Date().getFullYear();
                        setForm((prev) => ({
                            ...prev,
                            application_code: `APP-${year}-0001`,
                        }));
                    }
                }
            };

            fetchNextCode();
        }

        return () => {
            isMounted = false;
        };
    }, [isEditing, applicationId, activeCompany?.id]);

    // Dynamically fetch fresh designations when department changes
    useEffect(() => {
        if (!form.department_id) return;

        let isMounted = true;
        const fetchDeptDesignations = async () => {
            try {
                const res = await api.get("/company/designations", {
                    params: { per_page: 200, department_id: form.department_id },
                    headers: getCompanyHeaders(),
                });
                if (isMounted && res.data?.success && res.data?.data) {
                    const deptDesigs = res.data.data;
                    setDesignations((prev) => {
                        const map = new Map();
                        prev.forEach((d) => map.set(String(d.id), d));
                        deptDesigs.forEach((d) => map.set(String(d.id), d));
                        return Array.from(map.values());
                    });
                }
            } catch (err) {
                console.warn("Could not fetch designations for department:", err);
            }
        };

        fetchDeptDesignations();

        return () => {
            isMounted = false;
        };
    }, [form.department_id, activeCompany?.id]);

    // Auto-sync department when designation is present but department is not yet selected
    useEffect(() => {
        if (!form.department_id && form.designation_id && designations.length > 0) {
            const matchedDesig = designations.find(
                (d) => String(d.id) === String(form.designation_id)
            );
            if (matchedDesig?.department_id) {
                setForm((prev) => ({
                    ...prev,
                    department_id: String(matchedDesig.department_id),
                }));
            }
        }
    }, [designations, form.designation_id, form.department_id]);

    // Filter designations by selected department for authenticated company
    const filteredDesignations = designations.filter((desig) => {
        if (!form.department_id) return false;
        return (
            String(desig.department_id) === String(form.department_id) ||
            String(desig.id) === String(form.designation_id)
        );
    });

    const handleChange = (e) => {
        const { name, value } = e.target;
        setForm((prev) => {
        const sanitizedValue =
            name === 'phone' || name === 'alternate_phone'
                ? value.replace(/\D/g, '').slice(0, 10)
                : value;

        const updated = {
            ...prev,
            [name]: sanitizedValue,
        };
        

            // If department changes, reset designation if it doesn't belong to the new department
            if (name === "department_id") {
                const currentDesig = designations.find((d) => String(d.id) === String(prev.designation_id));
                if (currentDesig && String(currentDesig.department_id) !== String(value)) {
                    updated.designation_id = "";
                }
            }

            // If designation changes and department is empty, auto-fill department
            if (name === "designation_id" && value && !prev.department_id) {
                const chosenDesig = designations.find((d) => String(d.id) === String(value));
                if (chosenDesig?.department_id) {
                    updated.department_id = String(chosenDesig.department_id);
                }
            }


            return updated;
        });

        if (errors[name]) {
            setErrors((prev) => ({ ...prev, [name]: undefined }));
        }
    };

    const handleResumeFileChange = (e) => {
        const file = e.target.files?.[0];
        if (file) {
            if (file.size > 10 * 1024 * 1024) {
                sweetAlert.error("Resume file size cannot exceed 10MB.");
                return;
            }
            setResumeFile(file);
        }
    };

    const handleAdditionalFileChange = (e) => {
        const file = e.target.files?.[0];
        if (file) {
            if (file.size > 10 * 1024 * 1024) {
                sweetAlert.error("Additional document file size cannot exceed 10MB.");
                return;
            }
            setAdditionalFile(file);
        }
    };

    const validate = () => {
        const newErrors = {};

        if (!form.first_name.trim()) {
            newErrors.first_name = "First name is required.";
        }

        if (!form.email.trim()) {
            newErrors.email = "Email address is required.";
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) {
            newErrors.email = "Please enter a valid email address.";
        }

        if (!form.phone.trim()) {
            newErrors.phone = "Phone number is required.";
        }

        setErrors(newErrors);
        return Object.keys(newErrors).length === 0;
    };

    const handleSubmit = async (e) => {
        e.preventDefault();

        if (!validate()) {
            sweetAlert.error("Please fill in all required fields accurately.");
            return;
        }

        setIsSubmitting(true);
        try {
            const headers = getCompanyHeaders();

            // Prepare payload
            const hasFiles = Boolean(resumeFile || additionalFile);
            let requestData;

            if (hasFiles) {
                const formData = new FormData();
                Object.keys(form).forEach((key) => {
                    if (form[key] !== null && form[key] !== undefined && form[key] !== "") {
                        formData.append(key, form[key]);
                    }
                });
                if (resumeFile) {
                    formData.append("resume", resumeFile);
                }
                if (additionalFile) {
                    formData.append("additional_document", additionalFile);
                }
                requestData = formData;
                headers["Content-Type"] = "multipart/form-data";
            } else {
                requestData = {
                    ...form,
                    total_experience_years: form.total_experience_years ? Number(form.total_experience_years) : null,
                    current_ctc: form.current_ctc ? Number(form.current_ctc) : null,
                    expected_ctc: form.expected_ctc ? Number(form.expected_ctc) : null,
                    department_id: form.department_id ? Number(form.department_id) : null,
                    designation_id: form.designation_id ? Number(form.designation_id) : null,
                    branch_id: form.branch_id ? Number(form.branch_id) : null,
                };
            }

            let response;
            if (isEditing) {
                if (hasFiles) {
                    requestData.append("_method", "PUT");
                    response = await api.post(
                        `/company/hiring-process/applications-update/${applicationId}`,
                        requestData,
                        { headers }
                    );
                } else {
                    response = await api.put(
                        `/company/hiring-process/applications-update/${applicationId}`,
                        requestData,
                        { headers }
                    );
                }
            } else {
                response = await api.post(
                    "/company/hiring-process/applications-store",
                    requestData,
                    { headers }
                );
            }

            if (response.data?.success) {
                await sweetAlert.success(
                    response.data.message ||
                        (isEditing
                            ? "Application updated successfully."
                            : "Application created successfully.")
                );
                navigateTo("/company/hiring-process/applications");
            } else {
                sweetAlert.error(response.data?.message || "Failed to save application.");
            }
        } catch (error) {
            console.error("Save application error:", error);
            const resErrors = error.response?.data?.errors;
            if (resErrors && typeof resErrors === "object") {
                const flat = {};
                Object.keys(resErrors).forEach((k) => {
                    flat[k] = Array.isArray(resErrors[k]) ? resErrors[k][0] : resErrors[k];
                });
                setErrors(flat);
                sweetAlert.error(error.response?.data?.message || "Validation failed. Check form fields.");
            } else {
                sweetAlert.error(error.response?.data?.message || "An unexpected error occurred.");
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    if (isLoading) {
        return (
            <div className="application-form-page">
                <div className="application-form-loading">
                    <Loader2 size={34} className="app-spinner" style={{ color: "#2563eb", marginBottom: "12px" }} />
                    <p>Loading application details...</p>
                </div>
            </div>
        );
    }

    return (
        <div className="application-form-page">
            {/* Header */}
            <div className="application-form-header">
                <div className="application-breadcrumb">
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/dashboard")}
                        className="application-breadcrumb-home"
                        aria-label="Dashboard"
                    >
                        <Building2 size={15} />
                    </button>
                    <span>/</span>
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/hiring-process/applications")}
                        className="application-breadcrumb-link"
                    >
                        Hiring Process
                    </button>
                    <span>/</span>
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/hiring-process/applications")}
                        className="application-breadcrumb-link"
                    >
                        Applications
                    </button>
                    <span>/</span>
                    <span className="application-breadcrumb-current">
                        {isEditing ? "Edit Application" : "Create Application"}
                    </span>
                </div>

                <div className="application-header-row">
                    <div className="application-title-section">
                        <div className="application-title-icon">
                            <UserCheck size={28} strokeWidth={2} />
                        </div>
                        <div>
                            <h1>{isEditing ? "Edit Application" : "New Job Application"}</h1>
                            <p>
                                {isEditing
                                    ? "Update candidate personal details, professional experience, and resume documents."
                                    : "Enter applicant personal details, professional experience, and resume documents."}
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        className="application-back-button"
                        onClick={() => navigateTo("/company/hiring-process/applications")}
                    >
                        <ArrowLeft size={16} />
                        <span>Back to Applications</span>
                    </button>
                </div>
            </div>

            {/* Form Card */}
            <form className="application-card" onSubmit={handleSubmit} noValidate>
                {/* Section 1: Candidate Personal Information */}
                <div className="application-section">
                    <div className="application-section-header">
                        <div className="application-section-icon">
                            <User size={20} />
                        </div>
                        <div className="application-section-title-wrap">
                            <h2>Candidate Information</h2>
                            <p>Personal and contact details of the applicant.</p>
                        </div>
                    </div>

                    <div className="application-form-grid">
                        {/* Application Code (Auto-generated & locked) */}
                        <div className="application-form-group full-width">
                            <label htmlFor="app_code">Application Code</label>
                            <div className="application-input-wrapper is-disabled">
                                <Tag size={15} className="field-icon" />
                                <input
                                    id="app_code"
                                    type="text"
                                    value={form.application_code || "Generating..."}
                                    disabled
                                    readOnly
                                />
                                <span className="auto-badge">
                                    <Lock size={11} /> Auto Generated
                                </span>
                            </div>
                            <span className="field-help">Unique tracking code assigned to this candidate application.</span>
                        </div>

                        {/* First Name */}
                        <div className="application-form-group">
                            <label htmlFor="first_name">
                                First Name <span className="required-mark">*</span>
                            </label>
                            <div className={`application-input-wrapper ${errors.first_name ? "has-error" : ""}`}>
                                <User size={15} className="field-icon" />
                                <input
                                    id="first_name"
                                    type="text"
                                    name="first_name"
                                    value={form.first_name}
                                    onChange={handleChange}
                                    placeholder="e.g. Rahul"
                                    maxLength={100}
                                    autoFocus={!isEditing}
                                />
                            </div>
                            {errors.first_name && (
                                <span className="field-error">{errors.first_name}</span>
                            )}
                        </div>

                        {/* Last Name */}
                        <div className="application-form-group">
                            <label htmlFor="last_name">Last Name</label>
                            <div className="application-input-wrapper">
                                <User size={15} className="field-icon" />
                                <input
                                    id="last_name"
                                    type="text"
                                    name="last_name"
                                    value={form.last_name}
                                    onChange={handleChange}
                                    placeholder="e.g. Sharma"
                                    maxLength={100}
                                />
                            </div>
                        </div>

                        {/* Email */}
                        <div className="application-form-group">
                            <label htmlFor="email">
                                Email Address <span className="required-mark">*</span>
                            </label>
                            <div className={`application-input-wrapper ${errors.email ? "has-error" : ""}`}>
                                <Mail size={15} className="field-icon" />
                                <input
                                    id="email"
                                    type="email"
                                    name="email"
                                    value={form.email}
                                    onChange={handleChange}
                                    placeholder="candidate@example.com"
                                    maxLength={150}
                                />
                            </div>
                            {errors.email && (
                                <span className="field-error">{errors.email}</span>
                            )}
                        </div>

                        {/* Primary Phone */}
                        <div className="application-form-group">
                            <label htmlFor="phone">
                                Primary Phone <span className="required-mark">*</span>
                            </label>
                            <div className={`application-input-wrapper ${errors.phone ? "has-error" : ""}`}>
                                <Phone size={15} className="field-icon" />
                                <input
                                    id="phone"
                                    type="tel"
                                    name="phone"
                                    inputMode="numeric"
                                    pattern="[0-9]{10}"
                                    minLength={10}
                                    maxLength={10}
                                    value={form.phone}
                                    onChange={(e) => {
                                        const digitsOnly = e.target.value.replace(/\D/g, '').slice(0, 10);
                                        setForm((prev) => ({ ...prev, phone: digitsOnly }));
                                    }}
                                    placeholder="e.g. 9876543210"
                                />
                            </div>
                            {errors.phone && (
                                <span className="field-error">{errors.phone}</span>
                            )}
                        </div>

                        {/* Alternate Phone */}
                        <div className="application-form-group">
                            <label htmlFor="alternate_phone">Alternate Phone</label>
                            <div className="application-input-wrapper">
                                <Phone size={15} className="field-icon" />
                                <input
                                    id="alternate_phone"
                                    type="tel"
                                    name="alternate_phone"
                                    inputMode="numeric"
                                    pattern="[0-9]{10}"
                                    minLength={10}
                                    maxLength={10}
                                    value={form.alternate_phone}
                                    onChange={handleChange}
                                    placeholder="Optional secondary phone"
                                   
                                />
                            </div>
                        </div>

                        {/* Current Location */}
                        <div className="application-form-group">
                            <label htmlFor="current_location">Current Location / City</label>
                            <div className="application-input-wrapper">
                                <MapPin size={15} className="field-icon" />
                                <input
                                    id="current_location"
                                    type="text"
                                    name="current_location"
                                    value={form.current_location}
                                    onChange={handleChange}
                                    placeholder="e.g. Noida, Delhi NCR"
                                    maxLength={200}
                                />
                            </div>
                        </div>

                        {/* Highest Qualification */}
                        <div className="application-form-group">
                            <label htmlFor="highest_qualification">Highest Qualification</label>
                            <div className="application-input-wrapper">
                                <GraduationCap size={15} className="field-icon" />
                                <input
                                    id="highest_qualification"
                                    type="text"
                                    name="highest_qualification"
                                    value={form.highest_qualification}
                                    onChange={handleChange}
                                    placeholder="e.g. B.Tech in Computer Science, MBA"
                                    maxLength={150}
                                />
                            </div>
                        </div>

                        {/* Date of Birth & Gender */}
                        <div className="application-form-group">
                            <label htmlFor="date_of_birth">Date of Birth</label>
                            <div className="application-input-wrapper">
                                <Calendar size={15} className="field-icon" />
                                <input
                                    id="date_of_birth"
                                    type="date"
                                    name="date_of_birth"
                                    value={form.date_of_birth}
                                    onChange={handleChange}
                                />
                            </div>
                        </div>

                        <div className="application-form-group">
                            <label htmlFor="gender">Gender</label>
                            <div className="application-select-wrapper">
                                <select
                                    id="gender"
                                    name="gender"
                                    value={form.gender}
                                    onChange={handleChange}
                                >
                                    <option value="">— Select Gender —</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                    <option value="Non-Binary">Non-Binary</option>
                                    <option value="Prefer not to say">Prefer not to say</option>
                                </select>
                                <ChevronDown size={15} className="select-chevron" />
                            </div>
                        </div>
                    </div>
                </div>

                {/* Section 2: Role, Department & Compensation */}
                <div className="application-section">
                    <div className="application-section-header">
                        <div className="application-section-icon role-icon">
                            <Briefcase size={20} />
                        </div>
                        <div className="application-section-title-wrap">
                            <h2>Role, Department & Experience</h2>
                            <p>Mapping to company structure and compensation expectations.</p>
                        </div>
                    </div>

                    <div className="application-form-grid">
                        {/* Company (Locked to active company) */}
                        <div className="application-form-group">
                            <label htmlFor="app_company">Company</label>
                            <div className="application-input-wrapper is-disabled">
                                <Building2 size={15} className="field-icon" />
                                <input
                                    id="app_company"
                                    type="text"
                                    value={
                                        activeCompany?.name
                                            ? `${activeCompany.name}${activeCompany.code ? ` (${activeCompany.code})` : ""}`
                                            : "Active Authenticated Company"
                                    }
                                    disabled
                                    readOnly
                                />
                                <span className="auto-badge">
                                    <Lock size={11} /> Locked
                                </span>
                            </div>
                            <span className="field-help">
                                Associated with your active portal company.
                            </span>
                        </div>

                        {/* Department */}
                        <div className="application-form-group">
                            <label htmlFor="department_id">Department</label>
                            <div className="application-select-wrapper">
                                <FolderTree size={15} className="select-icon" />
                                <select
                                    id="department_id"
                                    name="department_id"
                                    value={form.department_id}
                                    onChange={handleChange}
                                >
                                    <option value="">— Select Associated Department —</option>
                                    {departments.map((dept) => (
                                        <option key={dept.id} value={String(dept.id)}>
                                            {dept.name} {dept.department_code ? `(${dept.department_code})` : ""}
                                        </option>
                                    ))}
                                </select>
                                <ChevronDown size={15} className="select-chevron" />
                            </div>
                        </div>

                        {/* Designation */}
                        <div className="application-form-group">
                            <label htmlFor="designation_id">Designation / Role</label>
                            <div className="application-select-wrapper">
                                <Briefcase size={15} className="select-icon" />
                                <select
                                    id="designation_id"
                                    name="designation_id"
                                    value={form.designation_id}
                                    onChange={handleChange}
                                    disabled={!form.department_id}
                                >
                                    <option value="">
                                        {!form.department_id
                                            ? "— Select Department First —"
                                            : filteredDesignations.length === 0
                                            ? "— No Designations in this Department —"
                                            : "— Select Designation —"}
                                    </option>
                                    {filteredDesignations.map((desig) => (
                                        <option key={desig.id} value={String(desig.id)}>
                                            {desig.name} {desig.designation_code ? `(${desig.designation_code})` : ""}
                                        </option>
                                    ))}
                                </select>
                                <ChevronDown size={15} className="select-chevron" />
                            </div>
                            {!form.department_id && (
                                <span className="field-help" style={{ color: "#64748b" }}>
                                    Please select a department first to see associated designations.
                                </span>
                            )}
                            {form.department_id && filteredDesignations.length === 0 && (
                                <span className="field-help" style={{ color: "#b45309" }}>
                                    No designations found for the selected department.
                                </span>
                            )}
                        </div>

                        {/* Branch */}
                        {branches.length > 0 && (
                            <div className="application-form-group">
                                <label htmlFor="branch_id">Branch Office</label>
                                <div className="application-select-wrapper">
                                    <GitBranch size={15} className="select-icon" />
                                    <select
                                        id="branch_id"
                                        name="branch_id"
                                        value={form.branch_id}
                                        onChange={handleChange}
                                    >
                                        <option value="">— Select Branch —</option>
                                        {branches.map((b) => (
                                            <option key={b.id} value={String(b.id)}>
                                                {b.name} {b.code ? `(${b.code})` : ""}
                                            </option>
                                        ))}
                                    </select>
                                    <ChevronDown size={15} className="select-chevron" />
                                </div>
                            </div>
                        )}

                        {/* Total Experience Years */}
                        <div className="application-form-group">
                            <label htmlFor="total_experience_years">Experience (in Years)</label>
                            <div className="application-input-wrapper">
                                <Clock size={15} className="field-icon" />
                                <input
                                    id="total_experience_years"
                                    type="number"
                                    step="0.5"
                                    min="0"
                                    max="50"
                                    name="total_experience_years"
                                    value={form.total_experience_years}
                                    onChange={handleChange}
                                    placeholder="e.g. 4.5"
                                />
                            </div>
                        </div>

                        {/* Current CTC */}
                        <div className="application-form-group">
                            <label htmlFor="current_ctc">Current CTC (LPA)</label>
                            <div className="application-input-wrapper">
                                <DollarSign size={15} className="field-icon" />
                                <input
                                    id="current_ctc"
                                    type="number"
                                    step="0.1"
                                    min="0"
                                    name="current_ctc"
                                    value={form.current_ctc}
                                    onChange={handleChange}
                                    placeholder="e.g. 8.5"
                                />
                            </div>
                        </div>

                        {/* Expected CTC */}
                        <div className="application-form-group">
                            <label htmlFor="expected_ctc">Expected CTC (LPA)</label>
                            <div className="application-input-wrapper">
                                <DollarSign size={15} className="field-icon" />
                                <input
                                    id="expected_ctc"
                                    type="number"
                                    step="0.1"
                                    min="0"
                                    name="expected_ctc"
                                    value={form.expected_ctc}
                                    onChange={handleChange}
                                    placeholder="e.g. 12.0"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                {/* Section 3: Resume & Documents */}
                <div className="application-section">
                    <div className="application-section-header">
                        <div className="application-section-icon">
                            <FileText size={20} />
                        </div>
                        <div className="application-section-title-wrap">
                            <h2>Resume & Documents</h2>
                            <p>Upload candidate resume document and additional documents (portfolio, assessments, certificates).</p>
                        </div>
                    </div>

                    <div className="application-form-grid">
                        {/* 1. Resume / Portfolio Link */}
                        <div className="application-form-group full-width">
                            <label>Resume / Portfolio Link <span className="required">*</span></label>

                            <div className="application-resume-actions">
                                {/* Download Resume Button */}
                                {form.resume_path && (
                                    <a
                                        href={form.resume_path}
                                        download
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="application-resume-button download"
                                        title="Download candidate resume"
                                        required
                                    >
                                        <Download size={16} />
                                        Download Resume
                                    </a>
                                )}

                                {/* Add Document URL */}
                                <div className="application-input-wrapper">
                                    <LinkIcon size={15} className="field-icon" />

                                    <input
                                        id="resume_path"
                                        type="url"
                                        name="resume_path"
                                        value={form.resume_path}
                                        onChange={handleChange}
                                        placeholder="Enter Resume or Portfolio URL (e.g. Google Drive, website link)"
                                    />
                                </div>

                                {/* Open Document URL */}
                                {form.resume_path && (
                                    <a
                                        href={form.resume_path}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="application-resume-button view"
                                        title="View resume in new tab"
                                    >
                                        <ExternalLink size={16} />
                                        View Document
                                    </a>
                                )}
                            </div>
                        </div>

                        {/* File Upload (Resume PDF, DOC) */}
                        <div className="application-form-group full-width">
                            <label htmlFor="resume_file">Upload Resume Document (PDF, DOC, DOCX)</label>
                            <div className="application-file-dropzone">
                                <Upload size={22} color="#1267e8" />
                                <div className="dropzone-text">
                                    <strong>{resumeFile ? resumeFile.name : (resumeDocName || "Choose a resume file or drag & drop")}</strong>
                                    <span>Supports PDF, DOC, DOCX up to 10MB</span>
                                </div>
                                <input
                                    id="resume_file"
                                    type="file"
                                    accept=".pdf,.doc,.docx"
                                    onChange={handleResumeFileChange}
                                />
                            </div>
                            {form.resume_path && !resumeFile && (
                                <span className="field-help" style={{ marginTop: "6px", display: "block" }}>
                                    Current attached file/link:{" "}
                                    <a
                                        href={form.resume_path}
                                        target="_blank"
                                        rel="noreferrer"
                                        style={{ color: "#1267e8", textDecoration: "underline" }}
                                    >
                                        {resumeDocName || "View Current Resume"}
                                    </a>
                                </span>
                            )}
                        </div>

                        {/* 2. Additional Document / Attachment Link */}
                        <div className="application-form-group full-width" style={{ marginTop: "16px", paddingTop: "16px", borderTop: "1px dashed #e2e8f0" }}>
                            <label>Additional Document / Attachment Link</label>

                            <div className="application-resume-actions">
                                {/* Download Additional Document Button */}
                                {form.additional_document_path && (
                                    <a
                                        href={form.additional_document_path}
                                        download
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="application-resume-button download"
                                        title="Download additional document"
                                    >
                                        <Download size={16} />
                                        Download Document
                                    </a>
                                )}

                                {/* Additional Document URL Input */}
                                <div className="application-input-wrapper">
                                    <LinkIcon size={15} className="field-icon" />

                                    <input
                                        id="additional_document_path"
                                        type="url"
                                        name="additional_document_path"
                                        value={form.additional_document_path}
                                        onChange={handleChange}
                                        placeholder="Enter Additional Document URL (e.g. Assessment, Certification, Google Drive)"
                                    />
                                </div>

                                {/* View Additional Document Button */}
                                {form.additional_document_path && (
                                    <a
                                        href={form.additional_document_path}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="application-resume-button view"
                                        title="View additional document in new tab"
                                    >
                                        <ExternalLink size={16} />
                                        View Document
                                    </a>
                                )}
                            </div>
                        </div>

                        {/* File Upload (Additional Document PDF, DOC, IMG) */}
                        <div className="application-form-group full-width">
                            <label htmlFor="additional_file">Upload Additional Document (PDF, DOC, DOCX, JPG, PNG)</label>
                            <div className="application-file-dropzone">
                                <Upload size={22} color="#1267e8" />
                                <div className="dropzone-text">
                                    <strong>{additionalFile ? additionalFile.name : (additionalDocName || "Choose an additional document or drag & drop")}</strong>
                                    <span>Supports PDF, DOC, DOCX, JPG, PNG up to 10MB</span>
                                </div>
                                <input
                                    id="additional_file"
                                    type="file"
                                    accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                                    onChange={handleAdditionalFileChange}
                                />
                            </div>
                            {form.additional_document_path && !additionalFile && (
                                <span className="field-help" style={{ marginTop: "6px", display: "block" }}>
                                    Current attached file/link:{" "}
                                    <a
                                        href={form.additional_document_path}
                                        target="_blank"
                                        rel="noreferrer"
                                        style={{ color: "#1267e8", textDecoration: "underline" }}
                                    >
                                        {additionalDocName || "View Current Document"}
                                    </a>
                                </span>
                            )}
                        </div>
                    </div>
                </div>

                {/* Actions */}
                <div className="application-form-actions">
                    <button
                        type="button"
                        className="application-cancel-button"
                        onClick={() => navigateTo("/company/hiring-process/applications")}
                        disabled={isSubmitting}
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        className="application-submit-button"
                        disabled={isSubmitting}
                    >
                        {isSubmitting ? (
                            <>
                                <Loader2 size={16} className="app-spinner" />
                                <span>Saving...</span>
                            </>
                        ) : isEditing ? (
                            <>
                                <Save size={16} />
                                <span>Update Application</span>
                            </>
                        ) : (
                            <>
                                <Plus size={17} strokeWidth={2.5} />
                                <span>Create Application</span>
                            </>
                        )}
                    </button>
                </div>
            </form>
        </div>
    );
}
