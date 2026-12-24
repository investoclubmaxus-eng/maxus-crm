import React, { useState } from "react";
import { Building2, Eye, EyeOff, KeyRound } from "lucide-react";
import api from "../../../services/api";
import "./EmployeeAuth.css";

export default function EmployeeLogin({ navigateTo, onLogin }) {
    const [form, setForm] = useState({
        company_code: "",
        email: "",
        password: "",
    });
    const [showPassword, setShowPassword] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState("");

    const handleSubmit = async (event) => {
        event.preventDefault();
        setSubmitting(true);
        setErrorMessage("");

        try {
            const response = await api.post("/employee/login", form);
            const { token, user, company } = response.data;

            localStorage.removeItem("auth_token");
            localStorage.removeItem("user");
            localStorage.removeItem("active_company");
            sessionStorage.setItem("auth_token", token);
            sessionStorage.setItem("user", JSON.stringify(user));
            sessionStorage.setItem("active_company", JSON.stringify(company));
            onLogin(user, company);
        } catch (error) {
            const errors = error.response?.data?.errors;
            const firstError = errors ? Object.values(errors).flat()[0] : null;
            setErrorMessage(firstError || error.response?.data?.message || "Unable to sign in.");
        } finally {
            setSubmitting(false);
        }
    };

    const update = (field) => (event) => {
        setForm((current) => ({ ...current, [field]: event.target.value }));
    };

    return (
        <main className="employee-auth-shell">
            <section className="employee-auth-card">
                <div className="employee-auth-icon"><KeyRound size={23} /></div>
                <p className="employee-auth-eyebrow">EMPLOYEE PORTAL</p>
                <h1>Sign in</h1>
                <p className="employee-auth-description">Use your company code and employee login credentials.</p>

                {errorMessage && <div className="employee-auth-error" role="alert">{errorMessage}</div>}

                <form onSubmit={handleSubmit}>
                    <label className="employee-auth-field">
                        <span>Company Code</span>
                        <div className="employee-auth-input">
                            <Building2 size={17} />
                            <input
                                type="text"
                                value={form.company_code}
                                onChange={update("company_code")}
                                autoComplete="organization"
                                required
                            />
                        </div>
                    </label>

                    <label className="employee-auth-field">
                        <span>Email Address</span>
                        <input
                            type="email"
                            value={form.email}
                            onChange={update("email")}
                            autoComplete="username"
                            required
                        />
                    </label>

                    <label className="employee-auth-field">
                        <span>Password</span>
                        <div className="employee-auth-password">
                            <input
                                type={showPassword ? "text" : "password"}
                                value={form.password}
                                onChange={update("password")}
                                autoComplete="current-password"
                                required
                            />
                            <button
                                type="button"
                                onClick={() => setShowPassword((shown) => !shown)}
                                aria-label={showPassword ? "Hide password" : "Show password"}
                            >
                                {showPassword ? <EyeOff size={17} /> : <Eye size={17} />}
                            </button>
                        </div>
                    </label>

                    <button className="employee-auth-submit" type="submit" disabled={submitting}>
                        {submitting ? "Signing in..." : "Sign in"}
                    </button>
                </form>

                <button className="employee-auth-back" type="button" onClick={() => navigateTo("/")}>
                    Back to CRM login
                </button>
            </section>
        </main>
    );
}
