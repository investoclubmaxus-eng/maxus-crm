import React, { useCallback, useEffect, useRef, useState } from "react";
import {
    Building2,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock,
    Eye,
    Loader2,
    MoreVertical,
    Pencil,
    RotateCcw,
    Search,
    UserCheck,
    UserPlus,
    Users,
    X,
    XCircle,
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

const formatDate = (value) => value
    ? new Date(`${value}`.replace(" ", "T")).toLocaleDateString("en-IN", { year: "numeric", month: "short", day: "numeric" })
    : "N/A";

const formatCandidateStatus = (value) => value
    ? value.replace(/_/g, " ").replace(/\b\w/g, (letter) => letter.toUpperCase())
    : "Not Created";

export default function Candidates({ navigateTo, company }) {
    const activeCompany = company || getStoredCompany();
    const headers = activeCompany?.id ? { "X-Company-Id": String(activeCompany.id) } : {};
    const [rows, setRows] = useState([]);
    const [branches, setBranches] = useState([]);
    const [loading, setLoading] = useState(true);
    const [search, setSearch] = useState("");
    const [debouncedSearch, setDebouncedSearch] = useState("");
    const [offerStatus, setOfferStatus] = useState("");
    const [candidateStatus, setCandidateStatus] = useState("all");
    const [branchId, setBranchId] = useState("");
    const [currentPage, setCurrentPage] = useState(1);
    const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, per_page: 15, total: 0 });
    const [stats, setStats] = useState({ total: 0, accepted: 0, rejected: 0, no_action: 0, expired: 0 });
    const [remarksModal, setRemarksModal] = useState(null);
    const [openActionsMenu, setOpenActionsMenu] = useState(null);
    const createMenuRef = useRef(null);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setDebouncedSearch(search);
            setCurrentPage(1);
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const load = useCallback(async (page = currentPage) => {
        setLoading(true);
        try {
            const response = await api.get("/company/candidates", {
                params: {
                    company_id: activeCompany?.id,
                    page,
                    per_page: 15,
                    branch_id: branchId || undefined,
                    offer_status: offerStatus || undefined,
                    candidate_status: candidateStatus !== "all" ? candidateStatus : undefined,
                },
                headers,
            });
            setRows(response.data.data || []);
            setBranches(response.data.filters?.branches || []);
            setStats(response.data.stats || { total: 0, accepted: 0, rejected: 0, no_action: 0, expired: 0 });
            setPagination(response.data.pagination || { current_page: 1, last_page: 1, per_page: 15, total: 0 });
        } catch (error) {
            sweetAlert.error(error.response?.data?.message || "Unable to load candidates.");
        } finally {
            setLoading(false);
        }
    }, [activeCompany?.id, branchId, offerStatus, candidateStatus, currentPage]);

    useEffect(() => {
        load();
    }, [load, debouncedSearch]);

    useEffect(() => {
        const handleOutsideClick = (event) => {
            if (createMenuRef.current && !createMenuRef.current.contains(event.target)) {
                setOpenActionsMenu(null);
            }
        };
        const handleEscape = (event) => {
            if (event.key === "Escape") {
                setOpenActionsMenu(null);
            }
        };

        document.addEventListener("click", handleOutsideClick);
        document.addEventListener("keydown", handleEscape);

        return () => {
            document.removeEventListener("click", handleOutsideClick);
            document.removeEventListener("keydown", handleEscape);
        };
    }, []);

    const navigateCandidateAction = (row, action) => {
        setOpenActionsMenu(null);

        if (action === "add" && row.can_create_candidate) {
            navigateTo(`/company/candidates/create/${row.offer_letter_id}`);
        } else if (action === "view" && row.has_candidate) {
            navigateTo(`/company/candidates/${row.candidate_id}`);
        } else if (action === "edit" && row.has_candidate) {
            navigateTo(`/company/candidates/${row.candidate_id}/edit`);
        }
    };

    const toggleActionsMenu = (event, row) => {
        event.stopPropagation();
        if (openActionsMenu?.row.offer_letter_id === row.offer_letter_id) {
            setOpenActionsMenu(null);
            return;
        }

        const rect = event.currentTarget.getBoundingClientRect();
        const menuHeight = row.has_candidate ? 86 : 46;
        const top = window.innerHeight - rect.bottom < menuHeight + 8
            ? rect.top - menuHeight - 6
            : rect.bottom + 6;

        setOpenActionsMenu({
            row,
            position: {
                top,
                left: Math.max(10, Math.min(rect.right - 185, window.innerWidth - 200)),
            },
        });
    };

    const visibleRows = rows.filter((row) => {
        const term = search.trim().toLowerCase();
        if (!term) return true;
        return [row.candidate_name, row.email, row.mobile_number, row.candidate_code]
            .some((value) => String(value || "").toLowerCase().includes(term));
    });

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
                    <span className="applications-breadcrumb-current">Candidates</span>
                </div>
                <div className="applications-header-row">
                    <div className="applications-title-section">
                        <div className="applications-title-icon">
                            <UserCheck size={28} strokeWidth={2} />
                        </div>
                        <div>
                            <h1>Candidate Management</h1>
                            <p>Review sent offers and create candidates only after acceptance and BGV approval.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div className="applications-stats-grid">
                <div className="applications-stat-card stat-total" onClick={() => { setOfferStatus(""); setCandidateStatus("all"); }}>
                    <div className="stat-card-icon"><Users size={22} /></div>
                    <div className="stat-card-content"><span className="stat-card-number">{stats.total}</span><span className="stat-card-label">Total Candidates</span></div>
                    <span className="stat-card-badge">All</span>
                </div>
                <div className="applications-stat-card stat-shortlisted" onClick={() => { setOfferStatus("accepted"); setCandidateStatus("all"); }}>
                    <div className="stat-card-icon"><CheckCircle2 size={22} /></div>
                    <div className="stat-card-content"><span className="stat-card-number">{stats.accepted}</span><span className="stat-card-label">Offers Accepted</span></div>
                    <span className="stat-card-badge success">Accepted</span>
                </div>
                <div className="applications-stat-card stat-hired" onClick={() => { setOfferStatus("declined"); setCandidateStatus("all"); }}>
                    <div className="stat-card-icon"><XCircle size={22} /></div>
                    <div className="stat-card-content"><span className="stat-card-number">{stats.rejected}</span><span className="stat-card-label">Offers Rejected</span></div>
                    <span className="stat-card-badge hired">Rejected</span>
                </div>
                <div className="applications-stat-card stat-screening" onClick={() => { setOfferStatus("awaiting_response"); setCandidateStatus("all"); }}>
                    <div className="stat-card-icon"><Clock size={22} /></div>
                    <div className="stat-card-content"><span className="stat-card-number">{stats.no_action}</span><span className="stat-card-label">No Action</span></div>
                    <span className="stat-card-badge warning">Pending</span>
                </div>
                <div className="applications-stat-card stat-interview" onClick={() => { setOfferStatus("acceptance_expired"); setCandidateStatus("all"); }}>
                    <div className="stat-card-icon"><X size={22} /></div>
                    <div className="stat-card-content"><span className="stat-card-number">{stats.expired}</span><span className="stat-card-label">Acceptance Expired</span></div>
                    <span className="stat-card-badge info">Expired</span>
                </div>
            </div>

            <div className="applications-main-container">
                <form
                    className="applications-filter-bar"
                    onSubmit={(event) => { event.preventDefault(); setDebouncedSearch(search); setCurrentPage(1); }}
                >
                    <div className="applications-search-wrapper">
                        <Search size={16} />
                        <input
                            type="text"
                            placeholder="Search by candidate name, email, mobile or candidate code..."
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        {search && (
                            <button type="button" className="search-clear-btn" onClick={() => setSearch("")}>
                                <X size={14} />
                            </button>
                        )}
                    </div>
                    <div className="applications-filter-controls">
                        <div className="applications-select-wrapper">
                            <select value={branchId} onChange={(event) => { setBranchId(event.target.value); setCurrentPage(1); }}>
                                <option value="">All Branches</option>
                                {branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
                            </select>
                            <ChevronDown size={15} />
                        </div>
                        <div className="applications-select-wrapper">
                            <select value={offerStatus} onChange={(event) => { setOfferStatus(event.target.value); setCurrentPage(1); }}>
                                <option value="">All Offer Statuses</option>
                                <option value="accepted">Accepted</option>
                                <option value="declined">Rejected</option>
                                <option value="awaiting_response">No Action</option>
                                <option value="acceptance_expired">Acceptance Expired</option>
                            </select>
                            <ChevronDown size={15} />
                        </div>
                        <div className="applications-select-wrapper">
                            <select value={candidateStatus} onChange={(event) => { setCandidateStatus(event.target.value); setCurrentPage(1); }}>
                                <option value="all">All Employee Statuses</option>
                                <option value="pending">Pending</option>
                                <option value="preboarding">Preboarding</option>
                                <option value="created">Created</option>
                                <option value="active">Active</option>
                                <option value="on_hold">On Hold</option>
                                <option value="terminated">Terminated</option>
                            </select>
                            <ChevronDown size={15} />
                        </div>
                        {(search || branchId || offerStatus || candidateStatus !== "all") && (
                            <button type="button" className="applications-reset-button" onClick={() => {
                                setSearch("");
                                setDebouncedSearch("");
                                setBranchId("");
                                setOfferStatus("");
                                setCandidateStatus("all");
                                setCurrentPage(1);
                            }}>
                                <RotateCcw size={14} /><span>Reset</span>
                            </button>
                        )}
                    </div>
                </form>

                <div className="applications-table-container">
                    <table className="applications-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Candidate</th>
                                <th>Location</th>
                                <th>Department &amp; Role</th>
                                <th>Joining Date</th>
                                <th>Offer Status</th>
                                <th>Employee Status</th>
                                <th>Remarks</th>
                                <th style={{ textAlign: "right" }}>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {loading ? (
                                <tr>
                                    <td colSpan={9}>
                                        <div className="applications-loading-state">
                                            <Loader2 size={30} className="app-spinner" style={{ color: "#2563eb", marginBottom: "10px" }} />
                                            <p>Loading candidates...</p>
                                        </div>
                                    </td>
                                </tr>
                            ) : visibleRows.length === 0 ? (
                                <tr>
                                    <td colSpan={9}>
                                        <div className="applications-empty-state">
                                            <div className="applications-empty-icon"><UserCheck size={36} /></div>
                                            <h3>No candidates found</h3>
                                            <p>No sent offer records matched your active filters.</p>
                                            {(search || branchId || offerStatus || candidateStatus !== "all") && (
                                                <button type="button" className="applications-empty-button" onClick={() => {
                                                    setSearch("");
                                                    setBranchId("");
                                                    setOfferStatus("");
                                                    setCandidateStatus("all");
                                                    setCurrentPage(1);
                                                }}>Reset Filters</button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ) : visibleRows.map((row) => (
                                <tr key={row.offer_letter_id}>
                                    <td>{row.serial_number}</td>
                                    <td>
                                        <div className="candidate-cell">
                                            <span className="candidate-name">{row.candidate_name}</span>
                                            <span className="candidate-qualification">{row.email}</span>
                                            <span className="candidate-qualification">{row.mobile_number || "N/A"}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div className="contact-cell">
                                            <span className="contact-item location">{row.branch_location || "Location N/A"}</span>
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
                                        <span className={`status-pill candidates-status candidates-status--${row.offer_response_status}`}>
                                            {row.offer_response_status === "rejected"
                                                ? "Rejected"
                                                : row.offer_response_status === "awaiting_response"
                                                    ? "No Action"
                                                    : row.offer_response_status === "acceptance_expired"
                                                        ? "Acceptance Expired"
                                                        : "Accepted"}
                                        </span>
                                    </td>
                                    <td>
                                        <span className={`candidate-status-pill candidate-status-pill--${row.has_candidate ? row.candidate_status : "not_created"}`}>
                                            {row.has_candidate ? formatCandidateStatus(row.candidate_status) : "Not Created"}
                                        </span>
                                    </td>
                                    <td>
                                        <button
                                            type="button"
                                            className="candidate-remarks-button"
                                            onClick={() => setRemarksModal({
                                                candidateName: row.candidate_name || "Candidate",
                                                remarks: row.offer_response_remarks,
                                            })}
                                        >
                                            <Eye size={14} /> View
                                        </button>
                                    </td>
                                    <td style={{ textAlign: "right" }}>
                                        {row.has_candidate || row.can_create_candidate ? (
                                            <button
                                                type="button"
                                                className={`action-icon-btn more ${openActionsMenu?.row.offer_letter_id === row.offer_letter_id ? "active" : ""}`}
                                                title="Candidate actions"
                                                aria-label={`Candidate actions for ${row.candidate_name || "candidate"}`}
                                                aria-haspopup="menu"
                                                aria-expanded={openActionsMenu?.row.offer_letter_id === row.offer_letter_id}
                                                onClick={(event) => toggleActionsMenu(event, row)}
                                            >
                                                <MoreVertical size={15} />
                                            </button>
                                        ) : (
                                            <span className="applications-muted-action">N/A</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {openActionsMenu && (
                    <div
                        ref={createMenuRef}
                        className="applications-action-menu"
                        role="menu"
                        style={{
                            position: "fixed",
                            top: `${openActionsMenu.position.top}px`,
                            left: `${openActionsMenu.position.left}px`,
                            zIndex: 9999,
                        }}
                    >
                        {openActionsMenu.row.has_candidate ? (
                            <>
                                <button
                                    type="button"
                                    className="menu-item"
                                    role="menuitem"
                                    onClick={() => navigateCandidateAction(openActionsMenu.row, "view")}
                                >
                                    <Eye size={14} />
                                    <span>View Details</span>
                                </button>
                                <button
                                    type="button"
                                    className="menu-item"
                                    role="menuitem"
                                    onClick={() => navigateCandidateAction(openActionsMenu.row, "edit")}
                                >
                                    <Pencil size={14} />
                                    <span>Edit Candidate</span>
                                </button>
                            </>
                        ) : (
                            <button
                                type="button"
                                className="menu-item"
                                role="menuitem"
                                onClick={() => navigateCandidateAction(openActionsMenu.row, "add")}
                            >
                                <UserPlus size={14} />
                                <span>Add Candidate</span>
                            </button>
                        )}
                    </div>
                )}

                {!loading && pagination.total > 0 && (
                    <div className="applications-pagination">
                        <div className="pagination-info">
                            Showing <strong>{((pagination.current_page - 1) * pagination.per_page) + 1}</strong> to{" "}
                            <strong>{Math.min(pagination.current_page * pagination.per_page, pagination.total)}</strong> of{" "}
                            <strong>{pagination.total}</strong> records
                        </div>
                        <div className="pagination-controls">
                            <button type="button" className="pagination-btn" disabled={pagination.current_page <= 1} onClick={() => setCurrentPage((page) => page - 1)}>
                                <ChevronLeft size={15} />
                            </button>
                            <span className="pagination-page">Page {pagination.current_page} of {pagination.last_page}</span>
                            <button type="button" className="pagination-btn" disabled={pagination.current_page >= pagination.last_page} onClick={() => setCurrentPage((page) => page + 1)}>
                                <ChevronRight size={15} />
                            </button>
                        </div>
                    </div>
                )}

                {remarksModal && (
                    <div className="candidate-remarks-backdrop" role="presentation" onClick={() => setRemarksModal(null)}>
                        <section
                            className="candidate-remarks-modal"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="candidate-remarks-title"
                            onClick={(event) => event.stopPropagation()}
                        >
                            <header>
                                <div>
                                    <h2 id="candidate-remarks-title">Offer Remarks</h2>
                                    <p>{remarksModal.candidateName}</p>
                                </div>
                                <button type="button" onClick={() => setRemarksModal(null)} aria-label="Close remarks">
                                    <X size={18} />
                                </button>
                            </header>
                            <p className="candidate-remarks-content">{remarksModal.remarks || "No remarks provided."}</p>
                            <footer>
                                <button type="button" onClick={() => setRemarksModal(null)}>Close</button>
                            </footer>
                        </section>
                    </div>
                )}
            </div>
        </div>
    );
}
