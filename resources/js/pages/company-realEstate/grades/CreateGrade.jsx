import React, { useEffect, useMemo, useState } from "react";
import {
    ArrowLeft,
    Award,
    Briefcase,
    Building2,
    Check,
    ChevronDown,
    FolderTree,
    Layers,
    Lock,
    Loader2,
    Plus,
    Save,
    Search,
    Tag,
    X,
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
    const [allDesignations, setAllDesignations] = useState([]);
    const [selectedDesignationIds, setSelectedDesignationIds] = useState([]);
    const [desigSearch, setDesigSearch] = useState("");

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

    // Load departments & designations
    useEffect(() => {
        let isMounted = true;

        const loadMetadata = async () => {
            try {
                const headers = getCompanyHeaders();
                const [deptRes, desigRes] = await Promise.allSettled([
                    api.get("/company/departments", {
                        params: { per_page: 100, status: "active" },
                        headers,
                    }),
                    api.get("/company/designations", {
                        params: { per_page: 250, status: "active" },
                        headers,
                    }),
                ]);

                if (isMounted) {
                    if (deptRes.status === "fulfilled" && deptRes.value.data?.success) {
                        setDepartments(deptRes.value.data.data || []);
                    }
                    if (desigRes.status === "fulfilled" && desigRes.value.data?.success) {
                        setAllDesignations(desigRes.value.data.data || []);
                    }
                }
            } catch (err) {
                console.warn("Unable to load departments/designations metadata:", err);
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

                        const assignedIds = (grade.designations || []).map((d) => d.id);
                        setSelectedDesignationIds(assignedIds);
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
            // When department changes, clear designation selections
            if (name === "department_id") {
                setSelectedDesignationIds([]);
            }
            return updated;
        });

        if (errors[name]) {
            setErrors((prev) => ({ ...prev, [name]: undefined }));
        }
    };

    // Toggle single designation selection
    const handleToggleDesignation = (id) => {
        setSelectedDesignationIds((prev) =>
            prev.includes(id) ? prev.filter((dId) => dId !== id) : [...prev, id]
        );
        if (errors.designation_ids) {
            setErrors((prev) => ({ ...prev, designation_ids: undefined }));
        }
    };

    // Remove single designation pill
    const handleRemoveDesignationPill = (id, e) => {
        e.stopPropagation();
        setSelectedDesignationIds((prev) => prev.filter((dId) => dId !== id));
    };

    // Select/deselect all designations visible
    const handleToggleAllVisible = (visibleDesigs) => {
        const visibleIds = visibleDesigs.map((d) => d.id);
        const allSelected = visibleIds.every((id) => selectedDesignationIds.includes(id));

        if (allSelected) {
            setSelectedDesignationIds((prev) => prev.filter((id) => !visibleIds.includes(id)));
        } else {
            setSelectedDesignationIds((prev) => [
                ...prev,
                ...visibleIds.filter((id) => !prev.includes(id)),
            ]);
        }
    };

    // Clear all selections
    const handleClearAllSelections = () => {
        setSelectedDesignationIds([]);
    };

    // Filtered designations based on selected department
    const filteredDesignations = useMemo(() => {
        // Only show designations for the selected department
        if (!form.department_id) return [];

        const deptId = Number(form.department_id);
        let filtered = allDesignations.filter((d) => Number(d.department_id) === deptId);

        // Apply search
        if (desigSearch.trim()) {
            const term = desigSearch.toLowerCase().trim();
            filtered = filtered.filter(
                (d) =>
                    d.name.toLowerCase().includes(term) ||
                    (d.designation_code && d.designation_code.toLowerCase().includes(term))
            );
        }

        return filtered;
    }, [allDesignations, desigSearch, form.department_id]);

    // Selected designations objects for the chips bar
    const selectedDesignationsList = useMemo(() => {
        return allDesignations.filter((d) => selectedDesignationIds.includes(d.id));
    }, [allDesignations, selectedDesignationIds]);

    // Department name helper
    const selectedDeptName = useMemo(() => {
        if (!form.department_id) return "";
        const dept = departments.find((d) => String(d.id) === String(form.department_id));
        return dept ? dept.name : "";
    }, [departments, form.department_id]);

    // Validate
    const validate = () => {
        const newErrors = {};

        if (!form.name.trim()) {
            newErrors.name = "Grade name is required.";
        }

        if (!form.department_id) {
            newErrors.department_id = "Department is required.";
        }

        if (selectedDesignationIds.length === 0) {
            newErrors.designation_ids = "Please assign at least one designation to this grade.";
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
                designation_ids: selectedDesignationIds,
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
                                    ? "Update grade details and reconfigure department-wise designation mappings."
                                    : "Define a corporate grade level and assign multiple designations from a department."}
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
                                        autoFocus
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
                                        Select the department this grade belongs to. Designations will be filtered accordingly.
                                    </span>
                                )}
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

                        {/* ===================================================
                            DEPARTMENT-WISE DESIGNATION ASSIGNMENT
                        ==================================================== */}
                        <div className="grade-desig-assignment-section">
                            <div className="grade-desig-assignment-header">
                                <div className="grade-desig-assignment-title">
                                    <h3>
                                        <Briefcase size={18} color="#1267e8" />
                                        Assign Designations to this Grade
                                    </h3>
                                    <p>
                                        {form.department_id
                                            ? `Showing designations under "${selectedDeptName}". Select one or more to assign to this grade.`
                                            : "Select a department above to view and assign designations."}
                                    </p>
                                </div>

                                <div className="grade-selected-count-badge">
                                    <Layers size={14} />
                                    <span>
                                        {selectedDesignationIds.length}{" "}
                                        {selectedDesignationIds.length === 1
                                            ? "Designation Selected"
                                            : "Designations Selected"}
                                    </span>
                                </div>
                            </div>

                            {/* Designation error */}
                            {errors.designation_ids && (
                                <div className="grade-desig-error-banner">
                                    <span className="grade-form-error">{errors.designation_ids}</span>
                                </div>
                            )}

                            {/* Selected Chips Bar */}
                            {selectedDesignationsList.length > 0 && (
                                <div className="grade-selected-chips-bar">
                                    <div className="grade-selected-chips-bar-header">
                                        <span>Currently Selected ({selectedDesignationsList.length}):</span>
                                        <button
                                            type="button"
                                            className="grade-clear-all-btn"
                                            onClick={handleClearAllSelections}
                                        >
                                            Clear All
                                        </button>
                                    </div>
                                    <div className="grade-selected-chips-list">
                                        {selectedDesignationsList.map((desig) => (
                                            <span key={desig.id} className="grade-selected-chip">
                                                <span>
                                                    <strong>{desig.name}</strong> ({desig.designation_code})
                                                </span>
                                                <button
                                                    type="button"
                                                    className="grade-chip-remove"
                                                    onClick={(e) => handleRemoveDesignationPill(desig.id, e)}
                                                    title="Remove designation"
                                                >
                                                    <X size={13} />
                                                </button>
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {/* Show content only if department is selected */}
                            {!form.department_id ? (
                                <div className="grade-desig-no-dept">
                                    <FolderTree size={32} color="#cbd5e1" />
                                    <p style={{ fontWeight: 600, margin: "10px 0 4px" }}>
                                        No Department Selected
                                    </p>
                                    <p style={{ margin: 0, fontSize: "13px", color: "#94a3b8" }}>
                                        Please select a department above to view available designations.
                                    </p>
                                </div>
                            ) : (
                                <>
                                    {/* Search + Select All Bar */}
                                    <div className="grade-desig-filter-bar">
                                        <div className="grade-desig-search-input-wrapper">
                                            <Search size={14} className="grade-field-icon" />
                                            <input
                                                type="text"
                                                className="grade-desig-search-input"
                                                placeholder="Search designations by name or code..."
                                                value={desigSearch}
                                                onChange={(e) => setDesigSearch(e.target.value)}
                                            />
                                        </div>

                                        {filteredDesignations.length > 0 && (
                                            <button
                                                type="button"
                                                className="grade-dept-select-all-btn"
                                                onClick={() => handleToggleAllVisible(filteredDesignations)}
                                            >
                                                {filteredDesignations.every((d) =>
                                                    selectedDesignationIds.includes(d.id)
                                                )
                                                    ? "Deselect All"
                                                    : "Select All"}
                                            </button>
                                        )}
                                    </div>

                                    {/* Designations Grid */}
                                    {filteredDesignations.length === 0 ? (
                                        <div
                                            style={{
                                                padding: "30px",
                                                textAlign: "center",
                                                background: "#ffffff",
                                                border: "1px dashed #cbd5e1",
                                                borderRadius: "8px",
                                                color: "#64748b",
                                            }}
                                        >
                                            <p style={{ margin: "0 0 6px", fontWeight: 600 }}>
                                                {desigSearch
                                                    ? "No designations match your search."
                                                    : `No designations found under "${selectedDeptName}".`}
                                            </p>
                                            <p style={{ margin: 0, fontSize: "12px" }}>
                                                {desigSearch
                                                    ? "Try a different search term."
                                                    : "Make sure designations are created under this department."}
                                            </p>
                                        </div>
                                    ) : (
                                        <div className="grade-desig-flat-grid">
                                            {filteredDesignations.map((desig) => {
                                                const isSelected = selectedDesignationIds.includes(desig.id);
                                                return (
                                                    <div
                                                        key={desig.id}
                                                        className={`grade-desig-item-card ${isSelected ? "selected" : ""}`}
                                                        onClick={() => handleToggleDesignation(desig.id)}
                                                    >
                                                        <div className="grade-desig-checkbox-custom">
                                                            {isSelected && <Check size={13} strokeWidth={3} />}
                                                        </div>

                                                        <div className="grade-desig-item-info">
                                                            <div className="grade-desig-item-name">
                                                                {desig.name}
                                                            </div>
                                                            <div className="grade-desig-item-meta">
                                                                <span className="grade-desig-code-tag">
                                                                    {desig.designation_code}
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </>
                            )}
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
