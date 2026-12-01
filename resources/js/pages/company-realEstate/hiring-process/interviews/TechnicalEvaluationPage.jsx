import React, { useEffect, useMemo, useRef, useState } from "react";
import "./TechnicalEvaluationPage.css";

const RATING_POINTS = {
    1: 1.3,
    2: 1.5,
    3: 2.0,
};
const RATING_LABELS = {
    1: "Average",
    2: "Good",
    3: "Excellent",
};

function getEvaluationStatus(score) {
    if (score <= 7) return "fail";
    if (score <= 8.5) return "on_hold";
    return "pass";
}

export default function TechnicalEvaluationPage() {
    const [evaluation, setEvaluation] = useState(null);
    const [answers, setAnswers] = useState({});
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [submitted, setSubmitted] = useState(false);
    const [error, setError] = useState("");
    const [ratingValidationVisible, setRatingValidationVisible] = useState(false);
    const [remarksValidationVisible, setRemarksValidationVisible] = useState(false);
    const ratingRefs = useRef({});
    const remarksRefs = useRef({});

    const endpoint = `${window.location.pathname}${window.location.search}`;

    useEffect(() => {
        let active = true;

        fetch(endpoint, {
            headers: { Accept: "application/json" },
        })
            .then(async (response) => {
                const result = await response.json();
                if (!response.ok) {
                    const loadError = new Error(result.message || "Unable to load this evaluation link.");
                    loadError.code = result.code;
                    throw loadError;
                }
                return result;
            })
            .then((result) => {
                if (!active) return;
                const data = result.data;
                setEvaluation(data);

                if (data.round?.submitted_at || data.round?.answers?.length) {
                    const savedAnswers = {};
                    (data.round.answers || []).forEach((answer) => {
                        savedAnswers[answer.question_id] = {
                            rating: Number(answer.rating),
                            remarks: answer.answer || "",
                        };
                    });
                    setAnswers(savedAnswers);
                    setSubmitted(true);
                }
            })
            .catch((loadError) => {
                if (!active) return;
                if (loadError.code === "evaluation_expired") {
                    window.location.replace(endpoint);
                    return;
                }
                setError(loadError.message);
            })
            .finally(() => {
                if (active) setLoading(false);
            });

        return () => {
            active = false;
        };
    }, [endpoint]);

    const questions = evaluation?.questions || [];
    const allRated = questions.length === 5
        && questions.every((question) => answers[question.id]?.rating);
    const allRemarksFilled = questions.length === 5
        && questions.every((question) => answers[question.id]?.remarks?.trim());
    const totalScore = useMemo(
        () => questions.reduce(
            (total, question) => total + (RATING_POINTS[answers[question.id]?.rating] || 0),
            0
        ),
        [answers, questions]
    );
    const resultStatus = allRated ? getEvaluationStatus(totalScore) : null;

    const updateAnswer = (questionId, values) => {
        setAnswers((current) => ({
            ...current,
            [questionId]: {
                ...current[questionId],
                ...values,
            },
        }));
    };

    const submitEvaluation = async (event) => {
        event.preventDefault();
        if (submitting || submitted) return;

        setRatingValidationVisible(true);
        if (!allRated) {
            const firstQuestionMissingRating = questions.find(
                (question) => !answers[question.id]?.rating
            );
            if (firstQuestionMissingRating) {
                ratingRefs.current[firstQuestionMissingRating.id]?.focus();
            }
            return;
        }

        setRemarksValidationVisible(true);
        if (!allRemarksFilled) {
            const firstQuestionMissingRemarks = questions.find(
                (question) => !answers[question.id]?.remarks?.trim()
            );
            if (firstQuestionMissingRemarks) {
                remarksRefs.current[firstQuestionMissingRemarks.id]?.focus();
            }
            return;
        }

        setSubmitting(true);
        setError("");

        try {
            const response = await fetch(endpoint, {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                },
                body: JSON.stringify({
                    answers: questions.map((question) => ({
                        question_id: question.id,
                        rating: answers[question.id].rating,
                        remarks: answers[question.id].remarks.trim(),
                    })),
                }),
            });
            const result = await response.json();
            if (!response.ok) {
                throw new Error(result.message || "Unable to submit this evaluation.");
            }

            setSubmitted(true);
            setEvaluation((current) => ({
                ...current,
                evaluation: result.data.evaluation,
                round: result.data.round,
            }));
        } catch (submitError) {
            setError(submitError.message);
        } finally {
            setSubmitting(false);
        }
    };

    if (loading) {
        return (
            <main className="technical-evaluation-page">
                <div className="technical-evaluation-panel" role="status">Loading Technical evaluation...</div>
            </main>
        );
    }

    return (
        <main className="technical-evaluation-page">
            <section className="technical-evaluation-panel">
                <header className="technical-evaluation-header">
                    <span className="technical-evaluation-eyebrow">Interview Evaluation</span>
                    <h1>Technical Round 2</h1>
                    {evaluation?.schedule?.application && (
                        <p>
                            Candidate: <strong>{evaluation.schedule.application.full_name}</strong>
                            {evaluation.schedule.interview_code && (
                                <> · {evaluation.schedule.interview_code}</>
                            )}
                        </p>
                    )}
                </header>

                {error && <div className="technical-evaluation-error" role="alert">{error}</div>}

                {submitted && (
                    <div className="technical-evaluation-notice" role="status">
                        This Technical evaluation has already been submitted and cannot be changed.
                    </div>
                )}

                {questions.length !== 5 ? (
                    <div className="technical-evaluation-error" role="alert">
                        Exactly five active Technical evaluation questions are required.
                    </div>
                ) : (
                    <form onSubmit={submitEvaluation}>
                        <div className="technical-question-list">
                            {questions.map((question, index) => {
                                const selectedRating = Number(answers[question.id]?.rating || 0);
                                const ratingMissing = ratingValidationVisible && !selectedRating;
                                const remarksMissing = remarksValidationVisible
                                    && !answers[question.id]?.remarks?.trim();

                                return (
                                    <section className="technical-question-card" key={question.id}>
                                        <div className="technical-question-heading">
                                            <span>Question {index + 1}</span>
                                            <strong>{question.question_text}</strong>
                                            <div className="technical-rating-control">
                                                <div
                                                    className={`technical-rating-options ${ratingMissing ? "invalid" : ""}`}
                                                    role="group"
                                                    aria-label={`Required rating for question ${index + 1}`}
                                                    aria-invalid={ratingMissing}
                                                >
                                                    {[1, 2, 3].map((rating) => (
                                                        <button
                                                            className={selectedRating >= rating ? "selected" : ""}
                                                            type="button"
                                                            key={rating}
                                                            disabled={submitted}
                                                            aria-label={`Rate ${rating} ${rating === 1 ? "star" : "stars"}`}
                                                            aria-pressed={selectedRating === rating}
                                                            ref={rating === 1 ? (element) => {
                                                                ratingRefs.current[question.id] = element;
                                                            } : undefined}
                                                            onClick={() => updateAnswer(question.id, {
                                                                rating: selectedRating === rating ? null : rating,
                                                            })}
                                                        >
                                                            {selectedRating >= rating ? "★" : "☆"}
                                                        </button>
                                                    ))}
                                                </div>
                                                {selectedRating > 0 && (
                                                    <span className={`technical-rating-description rating-${selectedRating}`} aria-live="polite">
                                                        {RATING_LABELS[selectedRating]}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                        <label htmlFor={`technical-remarks-${question.id}`}>
                                            Remarks / Observations <span className="technical-required-mark">*</span>
                                        </label>
                                        <textarea
                                            id={`technical-remarks-${question.id}`}
                                            rows={3}
                                            maxLength={5000}
                                            className={remarksMissing ? "invalid" : ""}
                                            aria-required="true"
                                            aria-invalid={remarksMissing}
                                            ref={(element) => {
                                                remarksRefs.current[question.id] = element;
                                            }}
                                            value={answers[question.id]?.remarks || ""}
                                            disabled={submitted}
                                            onChange={(event) => updateAnswer(question.id, {
                                                remarks: event.target.value,
                                            })}
                                        />
                                        {remarksMissing && (
                                            <span className="technical-field-error" role="alert">
                                                Please fill in this field.
                                            </span>
                                        )}
                                    </section>
                                );
                            })}
                        </div>

                        {allRated && (
                            <div className={`technical-score-summary ${resultStatus}`}>
                                <span>Technical Score</span>
                                <strong>{totalScore.toFixed(1)}</strong>
                                {/* <span className="technical-score-result">
                                    {resultStatus === "pass" ? "Pass" : resultStatus === "fail" ? "Fail" : "On Hold"}
                                </span> */}
                            </div>
                        )}

                        {!submitted && (
                            <button
                                className="technical-submit-button"
                                type="submit"
                                disabled={submitting}
                            >
                                {submitting ? "Submitting..." : "Submit Evaluation"}
                            </button>
                        )}
                    </form>
                )}
            </section>
        </main>
    );
}
