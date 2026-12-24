import React, { useEffect, useState } from "react";
import { CheckCircle2, Hash, Loader2, Save } from "lucide-react";
import api from "../../services/api";
import "./EmployeeCodeSettings.css";

const getErrorMessage = (error) => {
    const data = error.response?.data;
    const validationMessage = data?.errors
        ? Object.values(data.errors).flat()[0]
        : null;

    return validationMessage || data?.message || "Unable to save employee code settings.";
};

export default function EmployeeCodeSettings({ company }) {
    const [settings, setSettings] = useState(null);
    const [prefix, setPrefix] = useState("");
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState("");
    const [success, setSuccess] = useState("");

    const companyRequest = {
        params: { company_id: company?.id },
        headers: company?.id ? { "X-Company-Id": String(company.id) } : {},
    };

    useEffect(() => {
        let isMounted = true;

        const loadSettings = async () => {
            setLoading(true);
            setError("");

            try {
                const response = await api.get("/company/employee-code-settings", companyRequest);
                if (!isMounted) return;

                const loadedSettings = response.data?.data?.settings || null;
                setSettings(loadedSettings);
                setPrefix(loadedSettings?.code_prefix || "");
            } catch (requestError) {
                if (isMounted) {
                    setError(getErrorMessage(requestError));
                }
            } finally {
                if (isMounted) {
                    setLoading(false);
                }
            }
        };

        loadSettings();

        return () => {
            isMounted = false;
        };
    }, [company?.id]);

    const preview = prefix
        ? `${prefix}${String(settings?.next_number || 1).padStart(settings?.number_padding || 4, "0")}`
        : "—";

    const handlePrefixChange = (event) => {
        const value = event.target.value;
        if (!/^[A-Za-z]*$/.test(value)) {
            setError("Use English letters only; numbers, spaces, and symbols are not allowed.");
            setSuccess("");
            return;
        }

        setPrefix(value.toUpperCase());
        setError("");
        setSuccess("");
    };

    const saveSettings = async (event) => {
        event.preventDefault();
        if (saving || !prefix) return;

        setSaving(true);
        setError("");
        setSuccess("");

        try {
            const response = await api.put(
                "/company/employee-code-settings",
                { code_prefix: prefix },
                companyRequest,
            );
            const payload = response.data?.data;
            setSettings(payload?.settings || null);
            setSuccess(response.data?.message || "Employee code settings saved successfully.");
        } catch (requestError) {
            setError(getErrorMessage(requestError));
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="employee-code-settings-page">
            <header className="employee-code-settings-header">
                <div className="employee-code-settings-title">
                    <span className="employee-code-settings-icon"><Hash size={21} /></span>
                    <div>
                        <h1>Employee Code Settings</h1>
                        <p>Set the company-wide prefix used for all newly created employees.</p>
                    </div>
                </div>
            </header>

            {error && <div className="employee-code-settings-alert is-error" role="alert">{error}</div>}
            {success && (
                <div className="employee-code-settings-alert is-success" role="status">
                    <CheckCircle2 size={16} />
                    <span>{success}</span>
                </div>
            )}

            <section className="employee-code-settings-card">
                <div className="employee-code-settings-card-heading">
                    <div>
                        <h2>Employee Code Prefix</h2>
                        <p>Branches under this company share one continuous sequence.</p>
                    </div>
                    {settings?.is_active && <span className="employee-code-settings-status">Active</span>}
                </div>

                {loading ? (
                    <div className="employee-code-settings-loading">
                        <Loader2 className="employee-code-settings-spinner" size={20} />
                        Loading settings...
                    </div>
                ) : (
                    <form className="employee-code-settings-form" onSubmit={saveSettings}>
                        <div className="employee-code-settings-input-group">
                            <label htmlFor="employee-code-prefix">Prefix</label>
                            <input
                                id="employee-code-prefix"
                                type="text"
                                value={prefix}
                                onChange={handlePrefixChange}
                                maxLength={30}
                                autoComplete="off"
                                placeholder="MAXUS"
                                aria-describedby="employee-code-prefix-hint"
                            />
                            <small id="employee-code-prefix-hint">
                                1–30 English letters. Lowercase letters are converted to uppercase.
                            </small>
                        </div>

                        <div className="employee-code-settings-preview">
                            <span>Next code preview</span>
                            <strong>{preview}</strong>
                        </div>

                        <button
                            type="submit"
                            className="employee-code-settings-save"
                            disabled={saving || !prefix}
                        >
                            {saving ? <Loader2 className="employee-code-settings-spinner" size={17} /> : <Save size={17} />}
                            {saving ? "Saving..." : settings ? "Update" : "Save"}
                        </button>
                    </form>
                )}
            </section>

            <section className="employee-code-settings-note">
                <strong>Sequence behavior</strong>
                <p>
                    Updating the prefix affects new employees only. Existing employee codes stay unchanged,
                    and the sequence continues from its current number.
                </p>
            </section>
        </div>
    );
}
