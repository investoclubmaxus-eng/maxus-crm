import React, { useEffect, useState } from "react";
import { Clock } from "lucide-react";
import "./ManagementEvaluationPage.css";

function formatDate(value) {
    if (!value) return "—";

    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}

function EvaluationRound({ title, round }) {
    const answers = Array.isArray(round?.answers) ? round.answers : [];

    return (
        <section className="management-round-card">
            <header className="management-round-header">
                <h2>{title}</h2>
                <span className={`management-result-badge ${round?.result || "pending"}`}>
                    {(round?.result || "Pending").replace(/_/g, " ")}
                </span>
            </header>

            <div className="management-detail-grid">
                <div><span>Evaluator</span><strong>{round?.evaluator_name || "—"}</strong></div>
                <div><span>Score</span><strong>{round?.score != null ? `${Number(round.score).toFixed(1)}` : "—"}</strong></div>
                <div><span>Evaluated at</span><strong>{formatDate(round?.submitted_at)}</strong></div>
            </div>

            {answers.length > 0 ? (
                <div className="management-answer-list">
                    {answers.map((answer, index) => {
                        const rating = Number(answer.rating || 0);

                        return (
                            <article className="management-answer-card" key={`${title}-${index}`}>
                                <div className="management-answer-heading">
                                    <strong>Q{index + 1}. {answer.question_text}</strong>
                                    {answer.rating != null && (
                                        <span className="management-answer-rating" aria-label={`${rating} out of 3 stars`}>
                                            {"★".repeat(rating)}{"☆".repeat(Math.max(0, 3 - rating))}
                                            
                                        </span>
                                    )}
                                </div>
                                <p>{answer.remarks || "No remarks were provided."}</p>
                            </article>
                        );
                    })}
                </div>
            ) : (
                <p className="management-empty-note">No question-by-question evaluation was recorded for this round.</p>
            )}
        </section>
    );
}

export default function ManagementEvaluationPage() {
    const [evaluation, setEvaluation] = useState(null);
    const [remarks, setRemarks] = useState("");
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [submitted, setSubmitted] = useState(false);
    const [error, setError] = useState("");
    const [success, setSuccess] = useState("");
    const [remarksMissing, setRemarksMissing] = useState(false);
    const endpoint = `${window.location.pathname}${window.location.search}`;

    useEffect(() => {
        let active = true;

        fetch(endpoint, { headers: { Accept: "application/json" } })
            .then(async (response) => {
                const result = await response.json();
                if (!response.ok) {
                    throw new Error(result.message || "Unable to load this Management evaluation link.");
                }
                return result;
            })
            .then((result) => {
                if (!active) return;
                const data = result.data;
                setEvaluation(data);
                setRemarks(data.management_evaluation?.remarks || "");
                setSubmitted(Boolean(data.management_evaluation?.submitted_at));
            })
            .catch((loadError) => {
                if (active) setError(loadError.message);
            })
            .finally(() => {
                if (active) setLoading(false);
            });

        return () => {
            active = false;
        };
    }, [endpoint]);

    const submitDecision = async (decision) => {
        if (submitting || submitted) return;

        setRemarksMissing(true);
        if (!remarks.trim()) return;

        setSubmitting(true);
        setError("");
        setSuccess("");

        try {
            const response = await fetch(endpoint, {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                },
                body: JSON.stringify({ decision, remarks: remarks.trim() }),
            });
            const result = await response.json();
            if (!response.ok) {
                throw new Error(result.message || "Unable to submit this Management evaluation.");
            }

            setSubmitted(true);
            setEvaluation((current) => ({
                ...current,
                management_evaluation: result.data.management_evaluation,
                can_submit: false,
            }));
            setSuccess(result.message || "Management evaluation submitted.");
        } catch (submitError) {
            setError(submitError.message);
        } finally {
            setSubmitting(false);
        }
    };

    if (loading) {
        return (
            <main className="management-evaluation-page">
                <div className="management-evaluation-panel" role="status">Loading Management evaluation...</div>
            </main>
        );
    }

    if (!evaluation) {
        const unavailableMessage = error || "This Management evaluation link is unavailable.";
        const waitingForScheduledTime = unavailableMessage.toLowerCase().includes("scheduled interview time");

        return (
            <main className="management-unavailable-page">
                <section className="management-unavailable-card">
                    <header className="management-unavailable-brand">
                        <div className="management-unavailable-logo">MAXUS</div>
                        <p>Powering Performance. Managing Growth.</p>
                    </header>
                    <div className="management-unavailable-content">
                        <div className="management-unavailable-icon" aria-hidden="true">
                            <Clock size={24} />
                        </div>
                        <p className="management-unavailable-eyebrow">Interview Evaluation</p>
                        <h1>Management Round 3 Evaluation</h1>
                        <div className="management-unavailable-message" role="alert">
                            {unavailableMessage}
                        </div>
                        <p className="management-unavailable-help">
                            {waitingForScheduledTime
                                ? "Please return at the scheduled interview time to complete this evaluation."
                                : "Please use the latest invitation link or contact your hiring administrator for assistance."}
                        </p>
                    </div>
                    <footer className="management-unavailable-footer">
                        MAXUS &bull; Powering Performance. Managing Growth.
                    </footer>
                </section>
            </main>
        );
    }

    const candidate = evaluation.candidate || {};
    const management = evaluation.management_evaluation || {};
    const canSubmit = Boolean(evaluation.can_submit) && !submitted;

    return (
        <main className="management-evaluation-page">
            <section className="management-evaluation-panel">
                <header className="management-evaluation-header">
                    <span>Interview Evaluation</span>
                    <h1>Management Round 3</h1>
                    <p>
                        Candidate: <strong>{candidate.name || "—"}</strong>
                        {evaluation.schedule?.interview_code && <> · {evaluation.schedule.interview_code}</>}
                    </p>
                </header>

                {error && <div className="management-evaluation-error" role="alert">{error}</div>}
                {success && <div className="management-evaluation-success" role="status">{success}</div>}
                {submitted && (
                    <div className="management-evaluation-notice" role="status">
                        This Management evaluation has already been submitted and cannot be changed.
                    </div>
                )}
                {!canSubmit && !submitted && (
                    <div className="management-evaluation-notice" role="status">
                        {evaluation.eligibility_message || "This Management evaluation is not available for submission."}
                    </div>
                )}

                <section className="management-round-card">
                    <header className="management-round-header">
                        <h2>Candidate Details</h2>
                    </header>
                    <div className="management-detail-grid">
                        <div><span>Candidate Name</span><strong>{candidate.name || "—"}</strong></div>
                        <div><span>Email</span><strong>{candidate.email || "—"}</strong></div>
                        <div><span>Contact Number</span><strong>{candidate.phone || "—"}</strong></div>
                        <div><span>Designation</span><strong>{candidate.designation || "—"}</strong></div>
                        <div><span>Department</span><strong>{candidate.department || "—"}</strong></div>
                        <div><span>Branch</span><strong>{candidate.branch || "—"}</strong></div>
                        <div><span>Experience</span><strong>{candidate.experience_years ?? "—"} yrs</strong></div>
                        <div><span>Expected CTC</span><strong>{candidate.expected_ctc ? `₹${candidate.expected_ctc}` : "—"}</strong></div>
                        <div>
                            <span>Resume</span>
                            {candidate.resume_url
                                ? <a href={candidate.resume_url} target="_blank" rel="noreferrer">View / Download Resume</a>
                                : <strong>Not uploaded</strong>}
                        </div>
                    </div>
                </section>

                <EvaluationRound title="HR Round 1 — Read-only" round={evaluation.hr_evaluation} />
                <EvaluationRound title="Technical Round 2 — Read-only" round={evaluation.technical_evaluation} />

                <section className="management-round-card">
                    <header className="management-round-header">
                        <h2>Management Decision</h2>
                        {management.decision && (
                            <span className={`management-result-badge ${management.decision}`}>
                                {management.decision.replace(/_/g, " ")}
                            </span>
                        )}
                    </header>
                    <div className="management-detail-grid">
                        <div><span>Interviewer</span><strong>{management.evaluator_name || evaluation.schedule?.interviewer_name || "—"}</strong></div>
                        <div><span>Interview Date</span><strong>{formatDate(evaluation.schedule?.scheduled_at)}</strong></div>
                        <div><span>Evaluated at</span><strong>{formatDate(management.submitted_at)}</strong></div>
                    </div>
                    <label className="management-remarks-label" htmlFor="management-remarks">
                        Overall Management Remarks <span>*</span>
                    </label>
                    <textarea
                        id="management-remarks"
                        rows={5}
                        maxLength={5000}
                        value={remarks}
                        disabled={!canSubmit || submitting}
                        aria-invalid={remarksMissing && !remarks.trim()}
                        onChange={(event) => setRemarks(event.target.value)}
                        placeholder="Enter the overall management assessment and decision rationale..."
                    />
                    {remarksMissing && !remarks.trim() && (
                        <p className="management-field-error" role="alert">Management remarks are required.</p>
                    )}
                    {canSubmit && (
                        <div className="management-decision-actions">
                            <button type="button" className="reject" disabled={submitting} onClick={() => submitDecision("reject")}>
                                {submitting ? "Submitting..." : "Reject"}
                            </button>
                            <button type="button" className="hold" disabled={submitting} onClick={() => submitDecision("on_hold")}>
                                {submitting ? "Submitting..." : "On Hold"}
                            </button>
                            <button type="button" className="awaited" disabled={submitting} onClick={() => submitDecision("awaited")}>
                                {submitting ? "Submitting..." : "Awaited"}
                            </button>
                            <button type="button" className="pass" disabled={submitting} onClick={() => submitDecision("pass")}>
                                {submitting ? "Submitting..." : "Pass"}
                            </button>
                        </div>
                    )}
                </section>
            </section>
        </main>
    );
}
