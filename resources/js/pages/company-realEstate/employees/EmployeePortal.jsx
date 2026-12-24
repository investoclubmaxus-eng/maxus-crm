import React, { useEffect, useState } from "react";
import { LogOut, UserRound } from "lucide-react";
import api from "../../../services/api";
import "./EmployeeAuth.css";

const getStoredCompany = () => {
    try {
        const raw = sessionStorage.getItem("active_company") || localStorage.getItem("active_company");
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
};

const getStoredEmployee = () => {
    try {
        const raw = sessionStorage.getItem("user") || localStorage.getItem("user");
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
};

const formatDate = (value) => value
    ? new Date(`${value}T00:00:00`).toLocaleDateString("en-IN", { year: "numeric", month: "short", day: "numeric" })
    : "Not provided";

export default function EmployeePortal({ onLogout }) {
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState("");
    const [mustChangePassword, setMustChangePassword] = useState(
        () => Boolean(getStoredEmployee()?.must_change_password)
    );
    const [passwordForm, setPasswordForm] = useState({
        current_password: "",
        password: "",
        password_confirmation: "",
    });
    const [changingPassword, setChangingPassword] = useState(false);
    const company = getStoredCompany();

    useEffect(() => {
        let isMounted = true;

        if (mustChangePassword) {
            setLoading(false);
            return () => {
                isMounted = false;
            };
        }

        setLoading(true);
        api.get("/employee/me")
            .then((response) => {
                if (isMounted) {
                    setData(response.data);
                }
            })
            .catch((error) => {
                if (!isMounted) {
                    return;
                }
                if (error.response?.status === 401) {
                    onLogout();
                    return;
                }
                if (error.response?.status === 423) {
                    const employee = getStoredEmployee();
                    if (employee) {
                        sessionStorage.setItem("user", JSON.stringify({
                            ...employee,
                            must_change_password: true,
                        }));
                    }
                    setMustChangePassword(true);
                    return;
                }
                setErrorMessage(error.response?.data?.message || "Unable to load your employee profile.");
            })
            .finally(() => {
                if (isMounted) {
                    setLoading(false);
                }
            });

        return () => {
            isMounted = false;
        };
    }, [mustChangePassword, onLogout]);

    const changePassword = async (event) => {
        event.preventDefault();
        if (changingPassword) return;

        setChangingPassword(true);
        setErrorMessage("");
        try {
            const response = await api.post("/employee/change-password", passwordForm);
            const employee = getStoredEmployee();
            if (employee) {
                sessionStorage.setItem("user", JSON.stringify({
                    ...employee,
                    must_change_password: response.data.must_change_password,
                }));
            }
            setPasswordForm({
                current_password: "",
                password: "",
                password_confirmation: "",
            });
            setMustChangePassword(false);
        } catch (error) {
            const errors = error.response?.data?.errors;
            setErrorMessage(errors
                ? Object.values(errors).flat().join(" ")
                : error.response?.data?.message || "Unable to change your password.");
        } finally {
            setChangingPassword(false);
        }
    };

    const updatePassword = (field) => (event) => {
        setPasswordForm((current) => ({ ...current, [field]: event.target.value }));
    };

    const logout = async () => {
        setErrorMessage("");
        try {
            await api.post("/employee/logout");
            onLogout();
        } catch (error) {
            if (error.response?.status === 401) {
                onLogout();
                return;
            }
            setErrorMessage(error.response?.data?.message || "Unable to complete sign out. Please try again.");
        }
    };

    const employee = data?.employee;
    const profile = data?.profile;

    return (
        <main className="employee-portal-shell">
            <header className="employee-portal-header">
                <div>
                    <span className="employee-portal-brand">MAXUS CRM</span>
                    <span className="employee-portal-company">{company?.name || "Employee Portal"}</span>
                </div>
                <button type="button" className="employee-portal-logout" onClick={logout}>
                    <LogOut size={16} /> Sign out
                </button>
            </header>

            <section className="employee-portal-content">
                <div className="employee-portal-title">
                    <div className="employee-auth-icon"><UserRound size={23} /></div>
                    <div>
                        <p className="employee-auth-eyebrow">EMPLOYEE SELF-SERVICE</p>
                        <h1>{mustChangePassword ? "Change your password" : "My Profile"}</h1>
                    </div>
                </div>

                {errorMessage && <div className="employee-auth-error" role="alert">{errorMessage}</div>}

                {mustChangePassword ? (
                    <section className="employee-portal-card">
                        <h2>Set a new password</h2>
                        <p className="employee-password-change-description">
                            Your temporary password must be changed before you can access the employee portal.
                            Choose a new password with at least 12 characters, including uppercase and lowercase
                            letters, a number, and a symbol.
                        </p>
                        <form className="employee-change-password-form" onSubmit={changePassword}>
                            <label className="employee-auth-field">
                                <span>Current temporary password</span>
                                <input
                                    type="password"
                                    value={passwordForm.current_password}
                                    onChange={updatePassword("current_password")}
                                    autoComplete="current-password"
                                    required
                                />
                            </label>
                            <label className="employee-auth-field">
                                <span>New password</span>
                                <input
                                    type="password"
                                    value={passwordForm.password}
                                    onChange={updatePassword("password")}
                                    minLength={12}
                                    autoComplete="new-password"
                                    required
                                />
                            </label>
                            <label className="employee-auth-field">
                                <span>Confirm new password</span>
                                <input
                                    type="password"
                                    value={passwordForm.password_confirmation}
                                    onChange={updatePassword("password_confirmation")}
                                    minLength={12}
                                    autoComplete="new-password"
                                    required
                                />
                            </label>
                            <button className="employee-auth-submit" type="submit" disabled={changingPassword}>
                                {changingPassword ? "Changing password..." : "Change password"}
                            </button>
                        </form>
                    </section>
                ) : loading ? (
                    <div className="employee-portal-card">Loading your profile...</div>
                ) : employee ? (
                    <>
                        {employee.status === "pending" && (
                            <div className="employee-pending-notice">
                                Your employee account is pending. This portal is limited to your own profile while your account is pending.
                            </div>
                        )}

                        <section className="employee-portal-card">
                            <div className="employee-portal-card-heading">
                                <h2>Account Details</h2>
                                <span className={`employee-status employee-status--${employee.status}`}>
                                    {employee.status}
                                </span>
                            </div>
                            <dl className="employee-profile-grid">
                                <div><dt>Name</dt><dd>{employee.name}</dd></div>
                                <div><dt>Official Email</dt><dd>{employee.email}</dd></div>
                                <div><dt>Phone</dt><dd>{profile?.phone || "Not provided"}</dd></div>
                                <div><dt>Department</dt><dd>{profile?.department || "Not provided"}</dd></div>
                                <div><dt>Designation</dt><dd>{profile?.designation || "Not provided"}</dd></div>
                                <div><dt>Employment Type</dt><dd>{profile?.employment_type || "Not provided"}</dd></div>
                                <div><dt>Joining Date</dt><dd>{formatDate(profile?.joining_date)}</dd></div>
                            </dl>
                        </section>
                    </>
                ) : (
                    <div className="employee-portal-card">Your employee profile is not available.</div>
                )}
            </section>
        </main>
    );
}
