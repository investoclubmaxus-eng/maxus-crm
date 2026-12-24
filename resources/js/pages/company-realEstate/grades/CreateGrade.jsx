import React, { useEffect, useState } from "react";
import {
    ArrowLeft,
    Award,
    Building2,
    Check,
    ChevronDown,
    FolderTree,
    Lock,
    Loader2,
    Save,
    Tag,
} from "lucide-react";

import api from "../../../services/api";
import sweetAlert from "../../../utils/sweetAlert";
import "./CreateGrade.css";

const INITIAL_FORM = {
    grade_code: "",
    name: "",
    company_id: "",
    department_id: "",
    slug: "",
    status: "active",
    description: "",
};

export default function CreateGrade({
    navigateTo,
    gradeId,
    mode = "create",
    company,
}) {
    const isEditing = mode === "edit" && Boolean(gradeId);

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

    const [form, setForm] = useState({
        ...INITIAL_FORM,
        company_id: activeCompany?.id || "",
    });

    const [departments, setDepartments] = useState([]);

    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(isEditing);

    // Slugify helper (used internally, not shown in form)
    const slugify = (text) => {
        return text
            .toString()
            .toLowerCase()
            .trim()
            .replace(/\s+/g, "-")
            .replace(/[^\w-]+/g, "")
            .replace(/--+/g, "-");
    };

    // Load departments
    useEffect(() => {
        let isMounted = true;

        const loadMetadata = async () => {
            try {
                const response = await api.get("/company/departments", {
                    params: { per_page: 100, status: "active" },
                    headers: getCompanyHeaders(),
                });

                if (isMounted && response.data?.success) {
                    setDepartments(response.data.data || []);
                }
            } catch (err) {
                console.warn("Unable to load departments:", err);
            }
        };

        loadMetadata();
        return () => {
            isMounted = false;
        };
    }, [activeCompany?.id]);

    // Load initial code or existing grade
    useEffect(() => {
        let isMounted = true;

        if (isEditing) {
            const loadGrade = async () => {
                setIsLoading(true);
                try {
                    const response = await api.get(
                        `/company/grades-show/${gradeId}`,
                        { headers: getCompanyHeaders() }
                    );

                    const grade = response.data?.data;
                    if (isMounted && grade) {
                        setForm({
                            grade_code: grade.grade_code || "",
                            name: grade.name || grade.grade_name || "",
                            company_id: grade.company_id || activeCompany?.id || "",
                            department_id: grade.department_id ? String(grade.department_id) : "",
                            slug: grade.slug || "",
                            status: grade.status || "active",
                            description: grade.description || "",
                        });
                    }
                } catch (error) {
                    console.error("Load grade error:", error);
                    sweetAlert.error("Failed to load grade details.");
                } finally {
                    if (isMounted) setIsLoading(false);
                }
            };

            loadGrade();
        } else {
            // Fetch next code
            const fetchNextCode = async () => {
                try {
                    const response = await api.get("/company/grades/next-code", {
                        headers: getCompanyHeaders(),
                    });
                    if (isMounted && response.data?.code) {
                        setForm((prev) => ({
                            ...prev,
                            grade_code: response.data.code,
                        }));
                    }
                } catch (error) {
                    console.warn("Unable to fetch next grade code:", error);
                    if (isMounted) {
                        setForm((prev) => ({
                            ...prev,
                            grade_code: "GRD-001",
                        }));
                    }
                }
            };

            fetchNextCode();
        }

        return () => {
            isMounted = false;
        };
    }, [isEditing, gradeId, activeCompany?.id]);

    // Handle form change
    const handleChange = (e) => {
        const { name, value } = e.target;
        setForm((prev) => {
            const updated = { ...prev, [name]: value };
            if (name === "name" && !isEditing) {
                updated.slug = slugify(value);
            }
            return updated;
        });

        if (errors[name]) {
            setErrors((prev) => ({ ...prev, [name]: undefined }));
        }
    };

    // Validate
    const validate = () => {
        const newErrors = {};

        if (!form.name.trim()) {
            newErrors.name = "Grade name is required.";
        }

        if (!form.department_id) {
            newErrors.department_id = "Department is required.";
        }

        setErrors(newErrors);
        return Object.keys(newErrors).length === 0;
    };

    // Submit
    const handleSubmit = async (e) => {
        e.preventDefault();

        if (!validate()) {
            sweetAlert.error("Please fill in all required fields accurately.");
            return;
        }

        setIsSubmitting(true);
        try {
            const payload = {
                ...form,
                company_id: activeCompany?.id || form.company_id || null,
                department_id: form.department_id ? Number(form.department_id) : null,
            };

            const headers = getCompanyHeaders();
            let response;

            if (isEditing) {
                response = await api.put(
                    `/company/grades-update/${gradeId}`,
                    payload,
                    { headers }
                );
            } else {
                response = await api.post("/company/grades-store", payload, {
                    headers,
                });
            }

            if (response.data?.success) {
                await sweetAlert.success(
                    response.data.message ||
                        (isEditing
                            ? "Grade updated successfully."
                            : "Grade created successfully.")
                );
                navigateTo("/company/grades");
            } else {
                sweetAlert.error(response.data?.message || "Failed to save grade.");
            }
        } catch (error) {
            console.error("Save grade error:", error);
            const resErrors = error.response?.data?.errors;
            if (resErrors && typeof resErrors === "object") {
                const flat = {};
                Object.keys(resErrors).forEach((k) => {
                    flat[k] = Array.isArray(resErrors[k]) ? resErrors[k][0] : resErrors[k];
                });
                setErrors(flat);
                sweetAlert.error(
                    error.response?.data?.message ||
                        "Validation error. Please check highlighted fields."
                );
            } else {
                sweetAlert.error(
                    error.response?.data?.message || "An unexpected error occurred."
                );
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <div className="grade-create-page">
            {/* Header */}
            <div className="grade-page-header">
                <div className="grade-breadcrumb">
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/dashboard")}
                        className="grade-breadcrumb-home"
                        aria-label="Dashboard"
                    >
                        <Building2 size={15} />
                    </button>
                    <span>/</span>
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/grades")}
                        className="grade-breadcrumb-link"
                    >
                        Grades
                    </button>
                    <span>/</span>
                    <span className="grade-breadcrumb-current">
                        {isEditing ? "Edit Grade" : "Create Grade"}
                    </span>
                </div>

                <div className="grade-header-row">
                    <div className="grade-title-section">
                        <div className="grade-title-icon">
                            <Award size={26} strokeWidth={2} />
                        </div>
                        <div>
                            <h1>{isEditing ? "Edit Grade" : "Create New Grade"}</h1>
                            <p>
                                {isEditing
                                    ? "Update the grade information and department."
                                    : "Create a grade and assign it to a department."}
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        className="grade-back-button"
                        onClick={() => navigateTo("/company/grades")}
                    >
                        <ArrowLeft size={16} />
                        <span>Back to Grades</span>
                    </button>
                </div>
            </div>

            {/* Form Card */}
            <div className="grade-card">
                {isLoading ? (
                    <div className="grade-loading-card">
                        <Loader2
                            size={36}
                            className="grades-spinner"
                            style={{ margin: "0 auto 12px", color: "#1267e8" }}
                        />
                        <p style={{ margin: 0 }}>Loading grade details...</p>
                    </div>
                ) : (
                    <form onSubmit={handleSubmit} noValidate>
                        <div className="grade-card-header">
                            <div>
                                <h2>
                                    {isEditing ? "Grade Information" : "General Grade Details"}
                                </h2>
                                <p>
                                    Fields marked with <span className="required-mark">*</span> are required.
                                </p>
                            </div>
                        </div>

                        {/* Active Company Banner */}
                        {activeCompany && (
                            <div className="grade-company-banner">
                                <Building2 size={16} />
                                <div>
                                    Creating grade under active company:{" "}
                                    <strong>{activeCompany.name}</strong>{" "}
                                    {activeCompany.code ? `(${activeCompany.code})` : ""}
                                </div>
                            </div>
                        )}

                        <div className="grade-form-grid">
                            {/* Department — Required */}
                            <div className="grade-form-group">
                                <label htmlFor="department_id">
                                    Department Name <span className="required-mark">*</span>
                                </label>
                                <div className="grade-input-wrapper">
                                    <FolderTree size={16} className="grade-field-icon" />
                                    <select
                                        id="department_id"
                                        name="department_id"
                                        className={`grade-form-select ${errors.department_id ? "error" : ""}`}
                                        value={form.department_id}
                                        onChange={handleChange}
                                        autoFocus
                                        required
                                    >
                                        <option value="">— Select Department —</option>
                                        {departments.map((dept) => (
                                            <option key={dept.id} value={dept.id}>
                                                {dept.name} ({dept.department_code})
                                            </option>
                                        ))}
                                    </select>
                                    <ChevronDown size={15} className="grade-select-chevron" />
                                </div>
                                {errors.department_id ? (
                                    <span className="grade-form-error">{errors.department_id}</span>
                                ) : (
                                    <span className="grade-form-hint">
                                        Select the department this grade belongs to.
                                    </span>
                                )}
                            </div>

                            {/* Grade Name */}
                            <div className="grade-form-group">
                                <label htmlFor="grade_name">
                                    Grade Name <span className="required-mark">*</span>
                                </label>
                                <div className="grade-input-wrapper">
                                    <Award size={16} className="grade-field-icon" />
                                    <input
                                        id="grade_name"
                                        type="text"
                                        name="name"
                                        className={`grade-form-input ${errors.name ? "error" : ""}`}
                                        placeholder="e.g. Grade A, Senior Executive, Band 2"
                                        value={form.name}
                                        onChange={handleChange}
                                    />
                                </div>
                                {errors.name ? (
                                    <span className="grade-form-error">{errors.name}</span>
                                ) : (
                                    <span className="grade-form-hint">
                                        Enter the official title for this grade or rank.
                                    </span>
                                )}
                            </div>

                            {/* Grade Code — Auto-generated, Disabled */}
                            <div className="grade-form-group">
                                <label htmlFor="grade_code">
                                    Grade Code <span className="required-mark">*</span>
                                </label>
                                <div className="grade-input-wrapper grade-input-disabled">
                                    <Tag size={16} className="grade-field-icon" />
                                    <input
                                        id="grade_code"
                                        type="text"
                                        name="grade_code"
                                        className="grade-form-input"
                                        value={form.grade_code}
                                        disabled
                                        readOnly
                                        tabIndex={-1}
                                    />
                                    <Lock size={14} className="grade-field-icon-right" style={{ color: "#94a3b8" }} />
                                </div>
                                <span className="grade-form-hint">
                                    Auto-generated unique code — not editable.
                                </span>
                            </div>

                            {/* Status */}
                            <div className="grade-form-group">
                                <label>Grade Status</label>
                                <div className="grade-status-radios">
                                    <div
                                        className={`grade-status-radio-option ${
                                            form.status === "active" ? "selected active" : ""
                                        }`}
                                        onClick={() => setForm((prev) => ({ ...prev, status: "active" }))}
                                    >
                                        <Check size={16} />
                                        <span>Active</span>
                                    </div>

                                    <div
                                        className={`grade-status-radio-option ${
                                            form.status === "inactive" ? "selected inactive" : ""
                                        }`}
                                        onClick={() => setForm((prev) => ({ ...prev, status: "inactive" }))}
                                    >
                                        <Lock size={16} />
                                        <span>Inactive</span>
                                    </div>
                                </div>
                            </div>

                            {/* Description */}
                            <div className="grade-form-group full-width">
                                <label htmlFor="description">Description / Grade Criteria</label>
                                <textarea
                                    id="description"
                                    name="description"
                                    rows={3}
                                    className="grade-form-textarea"
                                    placeholder="Brief description of grade expectations, seniority band, or compensation scale..."
                                    value={form.description}
                                    onChange={handleChange}
                                />
                            </div>
                        </div>

                        {/* Form Actions Footer */}
                        <div className="grade-form-actions">
                            <button
                                type="button"
                                className="grade-btn-secondary"
                                onClick={() => navigateTo("/company/grades")}
                                disabled={isSubmitting}
                            >
                                Cancel
                            </button>

                            <button
                                type="submit"
                                className="grade-btn-primary"
                                disabled={isSubmitting}
                            >
                                {isSubmitting ? (
                                    <>
                                        <Loader2 size={16} className="grades-spinner" />
                                        <span>Saving Grade...</span>
                                    </>
                                ) : (
                                    <>
                                        <Save size={16} />
                                        <span>{isEditing ? "Update Grade" : "Save Grade"}</span>
                                    </>
                                )}
                            </button>
                        </div>
                    </form>
                )}
            </div>
        </div>
    );
}
