import React, { useEffect, useRef, useState } from "react";
import { CalendarCheck } from "lucide-react";
import "../interviews/InterviewDateTimePicker.css";

const WEEKDAYS = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];

const getCalendarDays = (month) => {
    const firstDay = new Date(month.getFullYear(), month.getMonth(), 1).getDay();
    const daysInMonth = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();

    return [
        ...Array(firstDay).fill(null),
        ...Array.from({ length: daysInMonth }, (_, index) => index + 1),
    ];
};

const formatDateLabel = (value) => {
    if (!value) {
        return "Select date";
    }

    return new Date(`${value}T12:00:00`).toLocaleDateString("en-US", {
        month: "short",
        day: "2-digit",
        year: "numeric",
    });
};

function BgvJoiningDatePicker({ id, label, value, onChange }) {
    const [isOpen, setIsOpen] = useState(false);
    const [calendarMonth, setCalendarMonth] = useState(() => {
        const selectedDate = value ? new Date(`${value}T12:00:00`) : new Date();
        return new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
    });
    const pickerRef = useRef(null);
    const triggerRef = useRef(null);

    useEffect(() => {
        if (value) {
            const selectedDate = new Date(`${value}T12:00:00`);
            setCalendarMonth(new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1));
        }
    }, [value]);

    useEffect(() => {
        if (!isOpen) {
            return undefined;
        }

        const closeOnOutsideClick = (event) => {
            if (!pickerRef.current?.contains(event.target)) {
                setIsOpen(false);
            }
        };
        const closeOnEscape = (event) => {
            if (event.key === "Escape") {
                setIsOpen(false);
                triggerRef.current?.focus();
            }
        };

        document.addEventListener("pointerdown", closeOnOutsideClick);
        document.addEventListener("keydown", closeOnEscape);

        return () => {
            document.removeEventListener("pointerdown", closeOnOutsideClick);
            document.removeEventListener("keydown", closeOnEscape);
        };
    }, [isOpen]);

    const selectDate = (day) => {
        if (!day) {
            return;
        }

        const selectedDate = new Date(
            calendarMonth.getFullYear(),
            calendarMonth.getMonth(),
            day
        );
        const year = selectedDate.getFullYear();
        const month = String(selectedDate.getMonth() + 1).padStart(2, "0");
        const date = String(selectedDate.getDate()).padStart(2, "0");

        onChange(`${year}-${month}-${date}`);
        setIsOpen(false);
    };

    const changeMonth = (amount) => {
        setCalendarMonth((month) =>
            new Date(month.getFullYear(), month.getMonth() + amount, 1)
        );
    };

    return (
        <div className="bgv-date-picker interview-date-time-group" ref={pickerRef}>
            <label
                id={`${id}-label`}
                className="interview-date-time-label"
                htmlFor={id}
            >
                {label}
            </label>
            <div className="interview-date-time-field">
                <button
                    type="button"
                    id={id}
                    ref={triggerRef}
                    aria-haspopup="dialog"
                    aria-expanded={isOpen}
                    aria-labelledby={`${id}-label`}
                    className={`interview-date-time-trigger ${isOpen ? "active" : ""}`}
                    onClick={() => setIsOpen((open) => !open)}
                >
                    <CalendarCheck size={16} />
                    <span>{formatDateLabel(value)}</span>
                </button>
                {isOpen && (
                    <div
                        className="interview-date-time-calendar-popover"
                        role="dialog"
                        aria-label={`${label} calendar`}
                    >
                        <div className="interview-date-time-calendar-header">
                            <button
                                type="button"
                                aria-label="Previous month"
                                onClick={() => changeMonth(-1)}
                            >
                                &lsaquo;
                            </button>
                            <strong>
                                {calendarMonth.toLocaleDateString("en-US", {
                                    month: "long",
                                    year: "numeric",
                                })}
                            </strong>
                            <button
                                type="button"
                                aria-label="Next month"
                                onClick={() => changeMonth(1)}
                            >
                                &rsaquo;
                            </button>
                        </div>
                        <div className="interview-date-time-weekdays">
                            {WEEKDAYS.map((day) => (
                                <span key={day}>{day}</span>
                            ))}
                        </div>
                        <div className="interview-date-time-calendar-grid">
                            {getCalendarDays(calendarMonth).map((day, index) => {
                                const year = calendarMonth.getFullYear();
                                const month = String(calendarMonth.getMonth() + 1).padStart(2, "0");
                                const date = day ? String(day).padStart(2, "0") : "";
                                const dateValue = day ? `${year}-${month}-${date}` : "";

                                return (
                                    <button
                                        type="button"
                                        key={`${day || "blank"}-${index}`}
                                        className={value === dateValue ? "selected" : ""}
                                        aria-label={
                                            day
                                                ? new Date(`${dateValue}T12:00:00`).toLocaleDateString(
                                                      "en-US",
                                                      {
                                                          weekday: "long",
                                                          month: "long",
                                                          day: "numeric",
                                                          year: "numeric",
                                                      }
                                                  )
                                                : undefined
                                        }
                                        aria-pressed={value === dateValue}
                                        disabled={!day}
                                        onClick={() => selectDate(day)}
                                    >
                                        {day || ""}
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}

export default BgvJoiningDatePicker;
