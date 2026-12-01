import React, { useEffect, useState } from "react";
import {
    ArrowRight,
    CheckCircle2,
    Loader2,
    XCircle,
} from "lucide-react";
import api from "../../../../services/api";
import "./AdminApprovalAction.css";

export default function AdminApprovalAction({ navigateTo }) {
    const [status, setStatus] = useState("loading");
    const [errorMessage, setErrorMessage] = useState("");
    const [resultMessage, setResultMessage] = useState("");
    const [remarks, setRemarks] = useState("");
    const [decision, setDecision] = useState("");

    const params = new URLSearchParams(window.location.search);
    const token = params.get("token");
    const companyId = params.get("company_id");
    const requestedAction = params.get("decision") || params.get("action");
    const initialEmailAction = ["approve", "reject"].includes(requestedAction) ? requestedAction : "";
    const [pendingAction, setPendingAction] = useState(initialEmailAction);
    const requestConfig = {
        headers: companyId ? { "X-Company-Id": companyId } : {},
    };

    useEffect(() => {
        let mounted = true;

        const loadReview = async () => {
            if (!token) {
                setErrorMessage("The secure review token is missing from this link.");
                setStatus("error");
                return;
            }

            try {
                await api.get(
                    `/hiring-process/loi-approvals/${encodeURIComponent(token)}`,
                    requestConfig
                );
                if (mounted) {
                    setStatus("ready");
                }
            } catch (error) {
                if (mounted) {
                    setErrorMessage(error.response?.data?.message || "This review link is invalid, expired, or no longer pending.");
                    setStatus("error");
                }
            }
        };

        loadReview();

        return () => {
            mounted = false;
        };
    }, [token, companyId]);

    const selectAction = (action) => {
        setErrorMessage("");
        setPendingAction(action);
    };

    const submitDecision = async (action) => {
        if (action === "reject" && !remarks.trim()) {
            setErrorMessage("Rejection remarks are required.");
            return;
        }

        setDecision(action);
        setStatus("submitting");
        setErrorMessage("");

        try {
            const response = await api.post(
                "/hiring-process/loi-approvals/respond",
                { token, action, remarks: remarks.trim() || null },
                requestConfig
            );
            setResultMessage(response.data?.message || "The LOI permission decision was recorded.");
            setStatus("complete");
        } catch (error) {
            setErrorMessage(error.response?.data?.message || "Unable to record the LOI permission decision.");
            setStatus("ready");
        }
    };

    const completed = status === "complete";

    return (
        <main className="admin-action-page">
            <section className="admin-action-card">
                {status === "loading" || status === "submitting" ? (
                    <div className="admin-action-header">
                        <div className="admin-action-icon loading"><Loader2 size={32} className="animate-spin" /></div>
                        <h1 className="admin-action-title">{status === "loading" ? "Loading secure review…" : "Recording decision…"}</h1>
                    </div>
                ) : status === "error" ? (
                    <div className="admin-action-header">
                        <div className="admin-action-icon rejected"><XCircle size={34} /></div>
                        <h1 className="admin-action-title">Unable to Open Review</h1>
                        <p className="admin-action-sub">{errorMessage}</p>
                        <button type="button" className="btn-crm-dashboard" onClick={() => navigateTo?.("/login")}>
                            <span>Sign in to Maxus CRM</span><ArrowRight size={16} />
                        </button>
                    </div>
                ) : completed ? (
                    <div className="admin-action-header">
                        <div className={`admin-action-icon ${decision === "approve" ? "approved" : "rejected"}`}>
                            {decision === "approve" ? <CheckCircle2 size={34} /> : <XCircle size={34} />}
                        </div>
                        <h1 className="admin-action-title">Permission {decision === "approve" ? "Approved" : "Rejected"}</h1>
                        <p className="admin-action-sub">{resultMessage}</p>
                        {decision === "approve" && <p className="admin-action-sub">The candidate has not been emailed. HR can preview and send the approved offer from the hiring workflow.</p>}
                    </div>
                ) : (
                    <>
                        <header className="admin-action-header">
                            <h1 className="admin-action-title">
                                {pendingAction === "approve"
                                    ? "Accept LOI Permission"
                                    : pendingAction === "reject"
                                        ? "Reject LOI Permission"
                                        : "LOI Permission Review"}
                            </h1>
                            <p className="admin-action-sub">
                                {pendingAction
                                    ? "Add your remarks and submit your decision."
                                    : "Choose whether to accept or reject this request."}
                            </p>
                        </header>
                        <div className="admin-action-body">
                            {pendingAction ? (
                                <form
                                    className="approval-remarks-form"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        submitDecision(pendingAction);
                                    }}
                                >
                                    <label className="approval-remarks-label" htmlFor="approval-remarks">
                                        Admin remarks {pendingAction === "reject" ? "(required)" : "(optional)"}
                                    </label>
                                    <textarea
                                        id="approval-remarks"
                                        rows={4}
                                        value={remarks}
                                        onChange={(event) => setRemarks(event.target.value)}
                                        placeholder="Enter your remarks."
                                        autoFocus
                                    />
                                    {errorMessage && <p className="approval-error" role="alert">{errorMessage}</p>}
                                    <div className="approval-actions">
                                        <button
                                            type="button"
                                            className="approval-cancel-button"
                                            onClick={() => {
                                                setPendingAction("");
                                                setErrorMessage("");
                                            }}
                                        >
                                            Cancel
                                        </button>
                                        <button
                                            type="submit"
                                            className={pendingAction === "approve" ? "approval-accept-button" : "approval-reject-button"}
                                        >
                                            {pendingAction === "approve" ? "Accept Permission" : "Reject Permission"}
                                        </button>
                                    </div>
                                </form>
                            ) : (
                                <div className="approval-actions">
                                    <button type="button" className="approval-reject-button" onClick={() => selectAction("reject")}>Reject</button>
                                    <button type="button" className="approval-accept-button" onClick={() => selectAction("approve")}>Accept</button>
                                </div>
                            )}
                        </div>
                    </>
                )}
            </section>
        </main>
    );
}
