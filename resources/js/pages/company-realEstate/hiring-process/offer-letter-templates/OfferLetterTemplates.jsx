import React, { useCallback, useEffect, useMemo, useState } from "react";
import {
    AlignCenter,
    AlignLeft,
    AlignRight,
    Bold,
    Download,
    Eye,
    FileClock,
    FileText,
    Heading2,
    Image,
    Italic,
    LoaderCircle,
    List,
    ListOrdered,
    Save,
    X,
} from "lucide-react";
import { EditorContent, useEditor } from "@tiptap/react";
import ImageExtension from "@tiptap/extension-image";
import TextAlign from "@tiptap/extension-text-align";
import StarterKit from "@tiptap/starter-kit";

import api from "../../../../services/api";
import "./OfferLetterTemplates.css";

const TEMPLATE_TYPES = [
    { value: "experienced", label: "Experienced Candidate" },
    { value: "fresher", label: "Trainee Candidate" },
    { value: "intern", label: "Intern Candidate" },
];

const PLACEHOLDERS = [
    "candidate_name",
    "candidate_email",
    "candidate_address",
    "company_name",
    "company_logo",
    "company_email",
    "company_address",
    "branch_name",
    "reporting_location",
    "work_location",
    "designation",
    "department",
    "offer_date",
    "joining_date",
    "annual_ctc",
    "experience_years",
    "experience_months",
    "authorized_person_signature",
    "authorized_person_designation",
    "reporting_manager",
    "internship_duration",
    "stipend_amount",
    "stipend_period",
];

const API_PATH = "/company/hiring-process/offer-letter-templates";

const createEmptyTemplate = (type, company) => ({
    template_type: type,
    name: `${TEMPLATE_TYPES.find((item) => item.value === type)?.label || "Offer"} Letter`,
    company_name: company?.company_name || company?.name || "",
    company_address: company?.company_address || company?.address || "",
    company_email: company?.company_email || company?.email || "",
    company_phone: company?.company_phone || company?.phone || "",
    logo_path: company?.logo_path || "",
    authorized_person_signature_path: "",
    signature_image: null,
    remove_signature_image: false,
    authorized_person_designation: "",
    content_html: "",
});

const getErrorMessage = (error) => {
    const data = error.response?.data;
    const validationMessages = data?.errors
        ? Object.values(data.errors).flat()
        : [];

    return validationMessages.join(" ")
        || data?.message
        || error.message
        || "The request could not be completed.";
};

const getLogoUrl = (logoPath) => {
    const path = String(logoPath || "").trim();
    if (!path) return "";
    if (/^https?:\/\//i.test(path) || path.startsWith("/")) return path;
    if (path.startsWith("storage/")) return `/${path}`;
    return `/storage/${path}`;
};

const Editor = ({ content, logoPath, editable, onChange, editorKey }) => {
    const editor = useEditor(
        {
            extensions: [
                StarterKit,
                TextAlign.configure({ types: ["heading", "paragraph"] }),
                ImageExtension.configure({ allowBase64: false }),
            ],
            content: content || "<p></p>",
            editable,
            immediatelyRender: false,
            onUpdate: ({ editor: currentEditor }) => {
                onChange(currentEditor.getHTML());
            },
        },
        [editorKey],
    );

    useEffect(() => {
        editor?.setEditable(editable);
    }, [editable, editor]);

    const insertLogo = () => {
        const src = getLogoUrl(logoPath);
        if (src) {
            editor?.chain().focus().setImage({ src, alt: "Company logo" }).run();
        }
    };

    const loadMoreHistory = async () => {
        if (!history || history.page >= history.lastPage) return;

        setBusyTemplateId(history.template.id);
        setError("");

        try {
            const response = await api.get(
                `${API_PATH}/${history.template.id}/history?page=${history.page + 1}`,
            );
            const page = response.data?.data;
            setHistory((current) => ({
                ...current,
                versions: [...current.versions, ...(page?.data || [])],
                page: page?.current_page || current.page,
                lastPage: page?.last_page || current.lastPage,
            }));
        } catch (requestError) {
            setError(getErrorMessage(requestError));
        } finally {
            setBusyTemplateId(null);
        }
    };

    const insertPlaceholder = (event) => {
        const value = event.target.value;
        if (value) {
            editor?.chain().focus().insertContent(`{{${value}}}`).run();
            event.target.value = "";
        }
    };

    if (!editor) {
        return <div className="offer-template-editor-loading">Loading editor...</div>;
    }

    return (
        <div className={`offer-template-editor ${editable ? "" : "is-preview"}`}>
            {editable && (
                <div className="offer-template-toolbar" aria-label="Letter formatting">
                    <button
                        type="button"
                        aria-label="Bold"
                        title="Bold"
                        className={editor.isActive("bold") ? "is-active" : ""}
                        onClick={() => editor.chain().focus().toggleBold().run()}
                    >
                        <Bold size={16} />
                    </button>
                    <button
                        type="button"
                        aria-label="Italic"
                        title="Italic"
                        className={editor.isActive("italic") ? "is-active" : ""}
                        onClick={() => editor.chain().focus().toggleItalic().run()}
                    >
                        <Italic size={16} />
                    </button>
                    <button
                        type="button"
                        aria-label="Heading"
                        title="Heading"
                        className={editor.isActive("heading", { level: 2 }) ? "is-active" : ""}
                        onClick={() => editor.chain().focus().toggleHeading({ level: 2 }).run()}
                    >
                        <Heading2 size={16} />
                    </button>
                    <button
                        type="button"
                        aria-label="Bulleted list"
                        title="Bulleted list"
                        className={editor.isActive("bulletList") ? "is-active" : ""}
                        onClick={() => editor.chain().focus().toggleBulletList().run()}
                    >
                        <List size={16} />
                    </button>
                    <button
                        type="button"
                        aria-label="Numbered list"
                        title="Numbered list"
                        className={editor.isActive("orderedList") ? "is-active" : ""}
                        onClick={() => editor.chain().focus().toggleOrderedList().run()}
                    >
                        <ListOrdered size={16} />
                    </button>
                    <button
                        type="button"
                        aria-label="Align left"
                        title="Align left"
                        onClick={() => editor.chain().focus().setTextAlign("left").run()}
                    >
                        <AlignLeft size={16} />
                    </button>
                    <button
                        type="button"
                        aria-label="Align center"
                        title="Align center"
                        onClick={() => editor.chain().focus().setTextAlign("center").run()}
                    >
                        <AlignCenter size={16} />
                    </button>
                    <button
                        type="button"
                        aria-label="Align right"
                        title="Align right"
                        onClick={() => editor.chain().focus().setTextAlign("right").run()}
                    >
                        <AlignRight size={16} />
                    </button>
                    <button
                        type="button"
                        aria-label="Insert company logo"
                        title={logoPath ? "Insert company logo" : "Set a logo path first"}
                        disabled={!logoPath}
                        onClick={insertLogo}
                    >
                        <Image size={16} />
                    </button>
                    <label className="offer-template-placeholder-select">
                        Insert placeholder
                        <select defaultValue="" onChange={insertPlaceholder}>
                            <option value="" disabled>Select…</option>
                            {PLACEHOLDERS.map((placeholder) => (
                                <option key={placeholder} value={placeholder}>
                                    {placeholder}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
            )}
            <EditorContent editor={editor} />
        </div>
    );
};

const OfferLetterTemplates = ({ company }) => {
    const [templates, setTemplates] = useState([]);
    const [companyDetails, setCompanyDetails] = useState(null);
    const [selectedType, setSelectedType] = useState(null);
    const [form, setForm] = useState(null);
    const [previewMode, setPreviewMode] = useState(false);
    const [history, setHistory] = useState(null);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [busyTemplateId, setBusyTemplateId] = useState(null);
    const [error, setError] = useState("");
    const [notice, setNotice] = useState("");

    const loadTemplates = useCallback(async () => {
        setLoading(true);
        setError("");

        try {
            const response = await api.get(API_PATH);
            setTemplates(response.data?.data || []);
            setCompanyDetails(response.data?.company_details || null);
        } catch (requestError) {
            setError(getErrorMessage(requestError));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        setForm(null);
        setSelectedType(null);
        void loadTemplates();
    }, [company?.id, loadTemplates]);

    const templatesByType = useMemo(
        () => new Map(templates.map((template) => [template.template_type, template])),
        [templates],
    );
    const activeCompanyDetails = companyDetails || {
        company_name: company?.name || "",
        company_address: company?.address || "",
        company_email: company?.email || "",
        company_phone: company?.phone || "",
        logo_path: company?.logo_path || "",
    };

    const startCreate = (type) => {
        setSelectedType(type);
        setForm({ id: null, ...createEmptyTemplate(type, activeCompanyDetails) });
        setHistory(null);
        setPreviewMode(false);
        setError("");
        setNotice("");
    };

    const startEdit = (template) => {
        const version = template.current_version || {};
        setSelectedType(template.template_type);
        setForm({
            id: template.id,
            template_type: template.template_type,
            name: version.name || "",
            company_name: activeCompanyDetails.company_name,
            company_address: activeCompanyDetails.company_address || "",
            company_email: activeCompanyDetails.company_email || "",
            company_phone: activeCompanyDetails.company_phone || "",
            logo_path: activeCompanyDetails.logo_path || "",
            authorized_person_signature_path: version.authorized_person_signature_path || "",
            signature_image: null,
            remove_signature_image: false,
            authorized_person_designation: version.authorized_person_designation || "",
            content_html: version.content_html || "",
        });
        setHistory(null);
        setPreviewMode(false);
        setError("");
        setNotice("");
    };

    const updateForm = (field, value) => {
        setForm((current) => ({ ...current, [field]: value }));
    };

    const saveTemplate = async (event) => {
        event.preventDefault();
        setSaving(true);
        setError("");
        setNotice("");

        const versionPayload = {
            name: form.name.trim(),
            authorized_person_designation: form.authorized_person_designation,
            content_html: form.content_html || "",
        };
        const payload = new FormData();
        Object.entries(versionPayload).forEach(([key, value]) => payload.append(key, value));
        if (form.signature_image) {
            payload.append("signature_image", form.signature_image);
        }
        if (form.remove_signature_image) {
            payload.append("remove_signature_image", "1");
        }
        if (!form.id) {
            payload.append("template_type", form.template_type);
        } else {
            payload.append("_method", "PUT");
        }

        try {
            const response = form.id
                ? await api.post(`${API_PATH}/${form.id}`, payload)
                : await api.post(API_PATH, payload);
            const savedTemplate = response.data?.data;

            await loadTemplates();
            if (savedTemplate) {
                startEdit(savedTemplate);
            }
            setNotice("Template saved. Previous versions remain available in history.");
        } catch (requestError) {
            setError(getErrorMessage(requestError));
        } finally {
            setSaving(false);
        }
    };

    const toggleTemplateStatus = async (template) => {
        setBusyTemplateId(template.id);
        setError("");
        setNotice("");

        try {
            await api.patch(`${API_PATH}/${template.id}/status`, {
                is_active: !template.is_active,
            });
            await loadTemplates();
            setNotice(`Template ${template.is_active ? "deactivated" : "activated"}.`);
        } catch (requestError) {
            setError(getErrorMessage(requestError));
        } finally {
            setBusyTemplateId(null);
        }
    };

    const viewHistory = async (template) => {
        setBusyTemplateId(template.id);
        setError("");
        setHistory(null);

        try {
            const response = await api.get(`${API_PATH}/${template.id}/history?page=1`);
            const page = response.data?.data;
            setHistory({
                template,
                versions: page?.data || [],
                page: page?.current_page || 1,
                lastPage: page?.last_page || 1,
            });
        } catch (requestError) {
            setError(getErrorMessage(requestError));
        } finally {
            setBusyTemplateId(null);
        }
    };

    const downloadSample = async (template) => {
        setBusyTemplateId(template.id);
        setError("");

        try {
            const response = await api.get(`${API_PATH}/${template.id}/sample-pdf`, {
                responseType: "blob",
            });
            const blobUrl = URL.createObjectURL(response.data);
            const link = document.createElement("a");
            link.href = blobUrl;
            link.download = `offer-letter-${template.template_type}-sample.pdf`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(blobUrl), 1000);
        } catch (requestError) {
            let message = getErrorMessage(requestError);
            if (requestError.response?.data instanceof Blob) {
                try {
                    const responseText = await requestError.response.data.text();
                    const responseData = JSON.parse(responseText);
                    message = responseData.message || message;
                    if (responseData.errors) {
                        message = Object.values(responseData.errors).flat().join(" ");
                    }
                } catch {
                    message = "The sample PDF could not be generated.";
                }
            }
            setError(message);
        } finally {
            setBusyTemplateId(null);
        }
    };

    const activeTypeLabel = TEMPLATE_TYPES.find((item) => item.value === selectedType)?.label;
    const editorKey = `${form?.template_type || "new"}-${form?.id || "draft"}`;

    return (
        <main className="offer-template-page">
            <header className="offer-template-page-header">
                <div className="offer-template-heading">
                    <span className="offer-template-heading-icon"><FileText size={22} /></span>
                    <div>
                        <h1>Offer Letter Templates</h1>
                        <p>Manage company-specific templates and review saved versions.</p>
                    </div>
                </div>
                <button type="button" className="offer-template-secondary-button" onClick={loadTemplates} disabled={loading}>
                    {loading ? <LoaderCircle size={16} className="is-spinning" /> : "Refresh"}
                </button>
            </header>

            {error && <div className="offer-template-alert offer-template-alert--error" role="alert">{error}</div>}
            {notice && <div className="offer-template-alert offer-template-alert--success" role="status">{notice}</div>}

            <div className="offer-template-layout">
                <section className="offer-template-list-panel" aria-label="Template types">
                    <h2>Template types</h2>
                    {loading ? (
                        <p className="offer-template-empty"><LoaderCircle size={17} className="is-spinning" /> Loading templates...</p>
                    ) : (
                        <div className="offer-template-type-list">
                            {TEMPLATE_TYPES.map((type) => {
                                const template = templatesByType.get(type.value);
                                const currentVersion = template?.current_version;

                                return (
                                    <article
                                        key={type.value}
                                        className={`offer-template-type-card ${selectedType === type.value ? "is-selected" : ""}`}
                                    >
                                        <div className="offer-template-type-card-heading">
                                            <div>
                                                <h3>{type.label}</h3>
                                                <span className={`offer-template-status ${template?.is_active ? "is-active" : ""}`}>
                                                    {template ? (template.is_active ? "Active" : "Inactive") : "Not created"}
                                                </span>
                                            </div>
                                            {currentVersion && (
                                                <span className="offer-template-version">v{currentVersion.version}</span>
                                            )}
                                        </div>

                                        {template ? (
                                            <>
                                                <p className="offer-template-card-name">{currentVersion?.name || "Untitled template"}</p>
                                                <div className="offer-template-card-actions">
                                                    <button type="button" onClick={() => startEdit(template)}>Edit</button>
                                                    <button type="button" onClick={() => viewHistory(template)} disabled={busyTemplateId === template.id}>
                                                        <FileClock size={14} /> History
                                                    </button>
                                                    <button type="button" onClick={() => downloadSample(template)} disabled={busyTemplateId === template.id}>
                                                        <Download size={14} /> Sample PDF
                                                    </button>
                                                </div>
                                                <button
                                                    type="button"
                                                    className={`offer-template-status-button ${template.is_active ? "is-deactivate" : ""}`}
                                                    onClick={() => toggleTemplateStatus(template)}
                                                    disabled={busyTemplateId === template.id}
                                                >
                                                    {template.is_active ? "Deactivate" : "Activate"}
                                                </button>
                                            </>
                                        ) : (
                                            <button type="button" className="offer-template-create-button" onClick={() => startCreate(type.value)}>
                                                Create template
                                            </button>
                                        )}
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </section>

                <section className="offer-template-workspace">
                    {history ? (
                        <div className="offer-template-history">
                            <div className="offer-template-panel-heading">
                                <div>
                                    <h2>Version history</h2>
                                    <p>{history.template.current_version?.name || history.template.template_type}</p>
                                </div>
                                <button type="button" className="offer-template-icon-button" aria-label="Close history" onClick={() => setHistory(null)}>
                                    <X size={18} />
                                </button>
                            </div>
                            {history.versions.length === 0 ? (
                                <p className="offer-template-empty">No saved versions.</p>
                            ) : (
                                <>
                                    <ol className="offer-template-history-list">
                                        {history.versions.map((version) => (
                                            <li key={version.id}>
                                                <div className="offer-template-history-item">
                                                    <strong>Version {version.version}</strong>
                                                    <span>{new Date(version.created_at).toLocaleString()}</span>
                                                    <span>{version.name}</span>
                                                </div>
                                                <div className="offer-template-history-content">
                                                    <Editor
                                                        key={`history-${version.id}`}
                                                        editorKey={`history-${version.id}`}
                                                        content={version.content_html}
                                                        logoPath={version.logo_path}
                                                        editable={false}
                                                        onChange={() => {}}
                                                    />
                                                </div>
                                            </li>
                                        ))}
                                    </ol>
                                    {history.page < history.lastPage && (
                                        <button
                                            type="button"
                                            className="offer-template-secondary-button"
                                            onClick={loadMoreHistory}
                                            disabled={busyTemplateId === history.template.id}
                                        >
                                            {busyTemplateId === history.template.id ? "Loading..." : "Load older versions"}
                                        </button>
                                    )}
                                </>
                            )}
                        </div>
                    ) : form ? (
                        <form className="offer-template-form" onSubmit={saveTemplate}>
                            <div className="offer-template-panel-heading">
                                <div>
                                    <h2>{form.id ? "Edit template" : "Create template"}</h2>
                                    <p>{activeTypeLabel}                                    {form.id ? ` | Version ${templatesByType.get(form.template_type)?.current_version?.version || 1}` : ""}</p>
                                </div>
                                <button
                                    type="button"
                                    className="offer-template-icon-button"
                                    aria-label="Close editor"
                                    onClick={() => { setForm(null); setSelectedType(null); setPreviewMode(false); }}
                                >
                                    <X size={18} />
                                </button>
                            </div>

                            <div className="offer-template-fields">
                                <label>
                                    Template name
                                    <input required maxLength={150} value={form.name} onChange={(event) => updateForm("name", event.target.value)} />
                                </label>
                                <label>
                                    Company name
                                    <input disabled value={form.company_name} />
                                </label>
                                <label className="offer-template-field-wide">
                                    Company address
                                    <textarea disabled rows={2} value={form.company_address} />
                                </label>
                                <label>
                                    Company email
                                    <input disabled type="email" value={form.company_email} />
                                </label>
                                <label>
                                    Contact number
                                    <input disabled value={form.company_phone} />
                                </label>
                                <label className="offer-template-field-wide">
                                    Company logo path
                                    <input disabled value={form.logo_path} placeholder="No company logo configured" />
                                </label>
                                <p className="offer-template-company-details-note">
                                    Company details are read from the selected company profile. Update them in company management.
                                </p>
                                <label>
                                    Signatory designation
                                    <input value={form.authorized_person_designation} onChange={(event) => updateForm("authorized_person_designation", event.target.value)} />
                                </label>
                                <div className="offer-template-signature-field">
                                    <label>
                                        Authorized signature image
                                        <input
                                            type="file"
                                            accept="image/jpeg"
                                            onChange={(event) => {
                                                updateForm("signature_image", event.target.files?.[0] || null);
                                                updateForm("remove_signature_image", false);
                                            }}
                                        />
                                    </label>
                                    <span>JPG, up to 2 MB. Insert {"{{authorized_person_signature}}"} in the letter where it should appear.</span>
                                    {form.signature_image && (
                                        <span>Selected: {form.signature_image.name}</span>
                                    )}
                                    {form.authorized_person_signature_path && !form.remove_signature_image && (
                                        <div className="offer-template-signature-preview">
                                            <img
                                                src={getLogoUrl(form.authorized_person_signature_path)}
                                                alt="Current authorized signature"
                                            />
                                            <button
                                                type="button"
                                                className="offer-template-secondary-button"
                                                onClick={() => {
                                                    updateForm("authorized_person_signature_path", "");
                                                    updateForm("signature_image", null);
                                                    updateForm("remove_signature_image", true);
                                                }}
                                            >
                                                Remove signature
                                            </button>
                                        </div>
                                    )}
                                </div>
                            </div>

                            <div className="offer-template-content-heading">
                                <div>
                                    <h3>Letter content</h3>
                                    <p>Use the toolbar for formatting and insert placeholders where candidate-specific values belong.</p>
                                </div>
                                <button
                                    type="button"
                                    className="offer-template-secondary-button"
                                    onClick={() => setPreviewMode((current) => !current)}
                                >
                                    <Eye size={16} /> {previewMode ? "Edit content" : "Preview"}
                                </button>
                            </div>
                            {previewMode && (
                                <div className="offer-template-letter-preview">
                                    <div className="offer-template-letter-header">
                                        {form.logo_path && <img src={getLogoUrl(form.logo_path)} alt="" />}
                                        <div>
                                            <strong>{form.company_name || "Company name"}</strong>
                                            {form.company_address && <span>{form.company_address}</span>}
                                            {(form.company_email || form.company_phone) && (
                                                <span>{[form.company_email, form.company_phone].filter(Boolean).join(" | ")}</span>
                                            )}
                                        </div>
                                    </div>
                                    <Editor
                                        key={editorKey}
                                        editorKey={editorKey}
                                        content={form.content_html.replace(
                                            /\{\{\s*authorized_person_signature\s*\}\}/gi,
                                            form.authorized_person_signature_path
                                                ? `<img src="${getLogoUrl(form.authorized_person_signature_path)}" alt="Authorized signature" />`
                                                : "",
                                        )}
                                        logoPath={form.logo_path}
                                        editable={false}
                                        onChange={(html) => updateForm("content_html", html)}
                                    />
                                </div>
                            )}
                            {!previewMode && (
                                <Editor
                                    key={editorKey}
                                    editorKey={editorKey}
                                    content={form.content_html}
                                    logoPath={form.logo_path}
                                    editable
                                    onChange={(html) => updateForm("content_html", html)}
                                />
                            )}

                            <p className="offer-template-placeholder-help">
                                Available placeholders: {PLACEHOLDERS.map((placeholder) => `{{${placeholder}}}`).join(", ")}
                            </p>
                            <div className="offer-template-form-actions">
                                <button type="submit" className="offer-template-primary-button" disabled={saving}>
                                    {saving ? <LoaderCircle size={16} className="is-spinning" /> : <Save size={16} />}
                                    {saving ? "Saving…" : "Save template"}
                                </button>
                            </div>
                        </form>
                    ) : (
                        <div className="offer-template-welcome">
                            <FileText size={34} />
                            <h2>Select a template type</h2>
                            <p>Create a template or edit one of the company's existing versions. Template wording is not prefilled.</p>
                        </div>
                    )}
                </section>
            </div>
        </main>
    );
};

export default OfferLetterTemplates;
