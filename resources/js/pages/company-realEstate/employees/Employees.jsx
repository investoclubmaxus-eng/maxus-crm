import React, { useCallback, useEffect, useRef, useState } from "react";
import {
    Ban,
    Building2,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Eye,
    Loader2,
    KeyRound,
    MoreVertical,
    Pencil,
    Search,
    ShieldCheck,
    Users,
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

const formatStatus = (value) => value
    ? value.replace(/_/g, " ").replace(/\b\w/g, (letter) => letter.toUpperCase())
    : "Not available";

const formatDate = (value) => value
    ? new Date(`${value}T00:00:00`).toLocaleDateString("en-IN", { year: "numeric", month: "short", day: "numeric" })
    : "N/A";

const formatExperience = (years, months) => {
    const yearCount = Number(years || 0);
    const monthCount = Number(months || 0);
    const yearLabel = `${yearCount} ${yearCount === 1 ? "year" : "years"}`;
    return monthCount
        ? `${yearLabel}, ${monthCount} ${monthCount === 1 ? "month" : "months"}`
        : yearLabel;
};

export default function Employees({ navigateTo, company }) {
    const activeCompany = company || getStoredCompany();
    const [rows, setRows] = useState([]);
    const [loading, setLoading] = useState(true);
    const [search, setSearch] = useState("");
    const [debouncedSearch, setDebouncedSearch] = useState("");
    const [currentPage, setCurrentPage] = useState(1);
    const [pagination, setPagination] = useState({
        current_page: 1,
        last_page: 1,
        per_page: 15,
        total: 0,
    });
    const [openMenuId, setOpenMenuId] = useState(null);
    const [actionMenuPosition, setActionMenuPosition] = useState({ top: 0, left: 0 });
    const actionMenuRef = useRef(null);
    const [approvalModal, setApprovalModal] = useState({
        open: false,
        row: null,
        otpSent: false,
        otp: "",
        sending: false,
        verifying: false,
    });

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setDebouncedSearch(search);
            setCurrentPage(1);
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const loadEmployees = useCallback(async () => {
        setLoading(true);
        try {
            const response = await api.get("/company/employees", {
                params: {
                    company_id: activeCompany?.id,
                    search: debouncedSearch || undefined,
                    page: currentPage,
                    per_page: 15,
                },
            });
            setRows(response.data.data || []);
            setPagination(response.data.pagination || {
                current_page: 1,
                last_page: 1,
                per_page: 15,
                total: 0,
            });
        } catch (error) {
            sweetAlert.error(error.response?.data?.message || "Unable to load employees.");
        } finally {
            setLoading(false);
        }
    }, [activeCompany?.id, currentPage, debouncedSearch]);

    useEffect(() => {
        loadEmployees();
    }, [loadEmployees]);

    useEffect(() => {
        const handleClickOutside = (event) => {
            if (actionMenuRef.current && !actionMenuRef.current.contains(event.target)) {
                setOpenMenuId(null);
            }
        };
        document.addEventListener("click", handleClickOutside);
        return () => document.removeEventListener("click", handleClickOutside);
    }, []);

    useEffect(() => {
        const closeMenu = () => setOpenMenuId(null);
        window.addEventListener("scroll", closeMenu, true);
        window.addEventListener("resize", closeMenu);
        return () => {
            window.removeEventListener("scroll", closeMenu, true);
            window.removeEventListener("resize", closeMenu);
        };
    }, []);

    const handleMenuToggle = (event, employeeId) => {
        event.stopPropagation();
        if (openMenuId === employeeId) {
            setOpenMenuId(null);
            return;
        }
        const rect = event.currentTarget.getBoundingClientRect();
        setActionMenuPosition({
            top: rect.bottom + 6,
            left: Math.max(10, rect.right - 175),
        });
        setOpenMenuId(employeeId);
    };

    const updateEmployeeStatus = async (row) => {
        const nextStatus = row.employee_status === "active" ? "inactive" : "active";
        if (
            nextStatus === "active"
            && !row.employment_form_submitted_at
        ) {
            sweetAlert.error("The employee must submit the employment details form before activation.");
            setOpenMenuId(null);
            return;
        }
        const confirmed = await sweetAlert.confirm(
            nextStatus === "active" ? "Activate Employee?" : "Inactive Employee?",
            `Set ${row.name || "this employee"} to ${nextStatus === "active" ? "Active" : "Inactive"}?`,
            nextStatus === "active" ? "Yes, Activate" : "Yes, Set Inactive"
        );
        if (!confirmed) return;

        try {
            await api.patch(
                `/company/employees/${row.employee_id}/status`,
                { status: nextStatus },
                {
                    params: { company_id: activeCompany?.id },
                    headers: activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {},
                }
            );
            await sweetAlert.success(`Employee is now ${nextStatus}.`);
            await loadEmployees();
        } catch (error) {
            sweetAlert.error(error.response?.data?.message || "Unable to update employee status.");
        } finally {
            setOpenMenuId(null);
        }
    };

    const clearSearch = () => {
        setSearch("");
        setDebouncedSearch("");
        setCurrentPage(1);
    };

    const openApprovalModal = (row) => {
        setOpenMenuId(null);
        setApprovalModal({
            open: true,
            row,
            otpSent: false,
            otp: "",
            sending: false,
            verifying: false,
        });
    };

    const sendApprovalOtp = async () => {
        if (!approvalModal.row || approvalModal.sending) return;
        setApprovalModal((current) => ({ ...current, sending: true }));
        try {
            await api.post(
                `/company/employees/${approvalModal.row.employee_id}/approval/send-otp`,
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
        if (!approvalModal.row || approvalModal.verifying) return;
        if (!/^\d{6}$/.test(approvalModal.otp)) {
            sweetAlert.error("Enter the 6-digit OTP.");
            return;
        }
        setApprovalModal((current) => ({ ...current, verifying: true }));
        try {
            await api.post(
                `/company/employees/${approvalModal.row.employee_id}/approval/verify`,
                { otp: approvalModal.otp },
                {
                    params: { company_id: activeCompany?.id },
                    headers: activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {},
                }
            );
            setApprovalModal({ open: false, row: null, otpSent: false, otp: "", sending: false, verifying: false });
            await sweetAlert.success("Employee approved successfully.");
            await loadEmployees();
        } catch (error) {
            sweetAlert.error(error.response?.data?.message || "OTP verification failed.");
            setApprovalModal((current) => ({ ...current, verifying: false }));
        }
    };

    return (
        <div className="applications-page">
            <div className="applications-page-header">
                <div className="applications-breadcrumb">
                    <button
                        type="button"
                        onClick={() => navigateTo("/company/dashboard")}
                        className="applications-breadcrumb-home"
                        aria-label="Dashboard"
                    >
                        <Building2 size={15} />
                    </button>
                    <span>/</span>
                    <span className="applications-breadcrumb-parent">Hiring Process</span>
                    <span>/</span>
                    <span className="applications-breadcrumb-current">Employees</span>
                </div>
                <div className="applications-header-row">
                    <div className="applications-title-section">
                        <div className="applications-title-icon">
                            <Users size={27} strokeWidth={2} />
                        </div>
                        <div>
                            <h1>Employees</h1>
                            <p>Review employee accounts and submitted employment details.</p>
                        </div>
                        {openMenuId !== null && (
                            <div
                                ref={actionMenuRef}
                                className="employee-actions-menu"
                                style={{
                                    top: `${actionMenuPosition.top}px`,
                                    left: `${actionMenuPosition.left}px`,
                                }}
                            >
                                {(() => {
                                    const openRow = rows.find((row) => row.employee_id === openMenuId);
                                    if (!openRow) return null;
                                    return (
                                        <>
                                            <button type="button" onClick={() => {
                                                setOpenMenuId(null);
                                                navigateTo(`/company/employees/${openRow.employee_id}`);
                                            }}>
                                                <Eye size={14} /> View Details
                                            </button>
                                            <button type="button" onClick={() => {
                                                setOpenMenuId(null);
                                                navigateTo(`/company/employees/${openRow.employee_id}/edit`);
                                            }}>
                                                <Pencil size={14} /> Edit Employee
                                            </button>
                                            {openRow.approval_status !== "approved" && openRow.employment_form_submitted_at && (
                                                <button type="button" onClick={() => openApprovalModal(openRow)}>
                                                    <ShieldCheck size={14} /> Approved Employee
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => updateEmployeeStatus(openRow)}
                                                disabled={
                                                    openRow.employee_status !== "active"
                                                    && !openRow.employment_form_submitted_at
                                                }
                                                title={
                                                    openRow.employee_status !== "active" && !openRow.employment_form_submitted_at
                                                        ? "Employment form must be submitted before activation"
                                                        : undefined
                                                }
                                            >
                                                {openRow.employee_status === "active"
                                                    ? <Ban size={14} />
                                                    : <CheckCircle2 size={14} />}
                                                {openRow.employee_status === "active" ? "Set Inactive" : "Set Active"}
                                            </button>
                                        </>
                                    );
                                })()}
                            </div>
                        )}
                    </div>
                    {approvalModal.open && (
                        <div className="employee-approval-backdrop" role="presentation" onClick={() => setApprovalModal({ open: false, row: null, otpSent: false, otp: "", sending: false, verifying: false })}>
                            <section className="employee-approval-modal" role="dialog" aria-modal="true" onClick={(event) => event.stopPropagation()}>
                                <header>
                                    <div className="employee-approval-icon"><ShieldCheck size={20} /></div>
                                    <div>
                                        <h2>Approve Employee</h2>
                                        <p>{approvalModal.row?.name || "Employee"} · {approvalModal.row?.email || "No official email"}</p>
                                    </div>
                                    <button type="button" onClick={() => setApprovalModal({ open: false, row: null, otpSent: false, otp: "", sending: false, verifying: false })} aria-label="Close">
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
                </div>
            </div>

            <div className="applications-main-container">
                <form
                    className="applications-filter-bar"
                    onSubmit={(event) => {
                        event.preventDefault();
                        setDebouncedSearch(search);
                        setCurrentPage(1);
                    }}
                >
                    <div className="applications-search-wrapper">
                        <Search size={16} />
                        <input
                            type="search"
                            placeholder="Search by name, employee code, email or phone..."
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            aria-label="Search employees"
                        />
                        {search && (
                            <button
                                type="button"
                                className="search-clear-btn"
                                onClick={clearSearch}
                                aria-label="Clear search"
                            >
                                <X size={14} />
                            </button>
                        )}
                    </div>
                </form>

                <div className="applications-table-container">
                    <table className="applications-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Employee Code</th>
                                <th>Employee</th>
                                <th>Department &amp; Designation</th>
                                <th>Joining Date</th>
                                <th>Employee Status</th>
                               
                                <th>Probation</th>
                               
                                <th style={{ textAlign: "right" }}>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {loading ? (
                                <tr>
                                   
                                    <td colSpan={9}>
                                        <div className="applications-loading-state">
                                            <Loader2 size={30} className="app-spinner" style={{ color: "#2563eb", marginBottom: "10px" }} />
                                            <p>Loading employees...</p>
                                        </div>
                                    </td>
                                </tr>
                            ) : rows.length === 0 ? (
                                <tr>
                                    <td colSpan={9}>
                                        <div className="applications-empty-state">
                                            <div className="applications-empty-icon"><Users size={36} /></div>
                                            <h3>No employees found</h3>
                                            <p>
                                                {search
                                                    ? "No employee accounts match your search."
                                                    : "Employee accounts will appear here after candidates are submitted."}
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                            ) : rows.map((row) => (
                                <tr key={row.employee_id}>
                                    <td>{row.serial_number}</td>
                                    <td>{row.employee_code || "N/A"}</td>
                                    <td>
                                        <div className="candidate-cell">
                                            <span className="candidate-name">{row.name || "Name not available"}</span>
                                            <span className="candidate-qualification">{row.email || "Email not available"}</span>
                                            <span className="candidate-qualification">Employee Code: {row.employee_code || "N/A"}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div className="role-cell">
                                            <span className="dept-tag">{row.department || "N/A"}</span>
                                            <span className="text-truncate">{row.designation || "N/A"}</span>
                                        </div>
                                    </td>
                                    <td>{formatDate(row.joining_date)}</td>
                                    <td>
                                        <span className={`candidate-status-pill candidate-status-pill--${row.employee_status || "unknown"}`}>
                                            {formatStatus(row.employee_status)}
                                        </span>
                                    </td>
                                   
                                    <td>{row.probation_period || "6 Months"}</td>
                                    
                                    <td style={{ textAlign: "right" }}>
                                        <button
                                            type="button"
                                            className="employee-action-button"
                                            onClick={(event) => handleMenuToggle(event, row.employee_id)}
                                            aria-label="Employee actions"
                                            disabled={row.employee_status === "pending"}
                                            title={row.employee_status === "pending" ? "Actions unavailable until the employee status changes" : "Employee actions"}
                                        >
                                            <MoreVertical size={16} />
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {!loading && pagination.total > 0 && (
                    <div className="applications-pagination">
                        <div className="pagination-info">
                            Showing <strong>{((pagination.current_page - 1) * pagination.per_page) + 1}</strong> to{" "}
                            <strong>{Math.min(pagination.current_page * pagination.per_page, pagination.total)}</strong> of{" "}
                            <strong>{pagination.total}</strong> employees
                        </div>
                        <div className="pagination-controls">
                            <button
                                type="button"
                                className="pagination-btn"
                                disabled={pagination.current_page <= 1}
                                onClick={() => setCurrentPage((page) => Math.max(1, page - 1))}
                                aria-label="Previous page"
                            >
                                <ChevronLeft size={15} />
                            </button>
                            <span className="pagination-page">Page {pagination.current_page} of {pagination.last_page}</span>
                            <button
                                type="button"
                                className="pagination-btn"
                                disabled={pagination.current_page >= pagination.last_page}
                                onClick={() => setCurrentPage((page) => Math.min(pagination.last_page, page + 1))}
                                aria-label="Next page"
                            >
                                <ChevronRight size={15} />
                            </button>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
