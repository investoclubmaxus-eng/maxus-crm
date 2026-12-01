import React, { useEffect, useState } from "react";
import { CalendarCheck, Clock } from "lucide-react";
import "./InterviewDateTimePicker.css";

const SCHEDULE_START_MINUTES = 10 * 60;
const SCHEDULE_END_MINUTES = 20 * 60;
const SCHEDULE_TIME_INTERVAL = 5;

const formatScheduleDateValue = (date) => {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");

    return `${year}-${month}-${day}`;
};

const formatScheduleTimeValue = (minutes) => {
    const hour = Math.floor(minutes / 60);
    const minute = minutes % 60;

    return `${String(hour).padStart(2, "0")}:${String(minute).padStart(2, "0")}`;
};

export const getAvailableScheduleTimes = (dateValue, currentTime = new Date()) => {
    const isToday = dateValue === formatScheduleDateValue(currentTime);
    const slotCount =
        (SCHEDULE_END_MINUTES - SCHEDULE_START_MINUTES) / SCHEDULE_TIME_INTERVAL + 1;

    return Array.from(
        { length: slotCount },
        (_, index) => SCHEDULE_START_MINUTES + index * SCHEDULE_TIME_INTERVAL
    )
        .filter((minutes) => {
            if (!isToday) {
                return true;
            }

            const timeValue = formatScheduleTimeValue(minutes);
            return new Date(`${dateValue}T${timeValue}:00`).getTime() > currentTime.getTime();
        })
        .map((minutes) => ({
            value: formatScheduleTimeValue(minutes),
            minutes,
            hour: Math.floor(minutes / 60),
            minute: minutes % 60,
        }));
};

export const getDefaultScheduleSlot = () => {
    const now = new Date();
    const todayValue = formatScheduleDateValue(now);
    const firstAvailableTime = getAvailableScheduleTimes(todayValue, now)[0];

    if (firstAvailableTime) {
        return { date: todayValue, time: firstAvailableTime.value };
    }

    const tomorrow = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
    return { date: formatScheduleDateValue(tomorrow), time: "10:00" };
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

const formatTimeLabel = (value) => {
    if (!value) {
        return "Select time";
    }

    const [hourValue, minuteValue] = value.split(":").map(Number);
    return new Date(2000, 0, 1, hourValue, minuteValue).toLocaleTimeString("en-US", {
        hour: "numeric",
        minute: "2-digit",
    });
};

const getCalendarDays = (month) => {
    const year = month.getFullYear();
    const monthIndex = month.getMonth();
    const firstDay = new Date(year, monthIndex, 1).getDay();
    const daysInMonth = new Date(year, monthIndex + 1, 0).getDate();

    return [
        ...Array(firstDay).fill(null),
        ...Array.from({ length: daysInMonth }, (_, index) => index + 1),
    ];
};

export default function InterviewDateTimePicker({
    dateValue,
    timeValue,
    onDateChange,
    onTimeChange,
    dateLabel = "Date *",
    timeLabel = "Start Time *",
}) {
    const [currentTime, setCurrentTime] = useState(() => new Date());
    const [showDatePicker, setShowDatePicker] = useState(false);
    const [showTimePicker, setShowTimePicker] = useState(false);
    const [timePickerValue, setTimePickerValue] = useState(timeValue);
    const [timePickerStage, setTimePickerStage] = useState("hour");
    const [calendarMonth, setCalendarMonth] = useState(() => {
        const selectedDate = dateValue ? new Date(`${dateValue}T12:00:00`) : new Date();
        return new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
    });

    useEffect(() => {
        const intervalId = window.setInterval(() => setCurrentTime(new Date()), 30000);

        return () => window.clearInterval(intervalId);
    }, []);

    useEffect(() => {
        if (!dateValue) {
            return;
        }

        const availableTimes = getAvailableScheduleTimes(dateValue, currentTime);

        if (availableTimes.length === 0) {
            const todayValue = formatScheduleDateValue(currentTime);

            if (dateValue <= todayValue) {
                const tomorrow = new Date(
                    currentTime.getFullYear(),
                    currentTime.getMonth(),
                    currentTime.getDate() + 1
                );
                onDateChange(formatScheduleDateValue(tomorrow));
                onTimeChange("10:00");
            }

            return;
        }

        if (!availableTimes.some(({ value }) => value === timeValue)) {
            onTimeChange(availableTimes[0].value);
        }
    }, [dateValue, timeValue, currentTime, onDateChange, onTimeChange]);

    useEffect(() => {
        if (!showTimePicker) {
            return;
        }

        const availableTimes = getAvailableScheduleTimes(dateValue, currentTime);

        if (!availableTimes.some(({ value }) => value === timePickerValue)) {
            setTimePickerValue(availableTimes[0]?.value || "");
        }
    }, [showTimePicker, dateValue, timePickerValue, currentTime]);

    useEffect(() => {
        if (dateValue) {
            const selectedDate = new Date(`${dateValue}T12:00:00`);
            setCalendarMonth(new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1));
        }
    }, [dateValue]);

    const availableScheduleTimes = getAvailableScheduleTimes(dateValue, currentTime);
    const availableHours = [
        ...new Set(availableScheduleTimes.map(({ hour }) => hour)),
    ];
    const selectedPickerHour = Number(timePickerValue.split(":")[0]) || 10;
    const selectedPickerMinute = Number(timePickerValue.split(":")[1]) || 0;
    const selectedPickerHour12 = selectedPickerHour % 12 || 12;
    const availablePeriods = [
        ...new Set(
            availableScheduleTimes.map(({ hour }) => (hour >= 12 ? "PM" : "AM"))
        ),
    ];
    const hourClockChoices = Array.from({ length: 12 }, (_, index) => {
        const value = index + 1;
        const hour = availableHours.find(
            (availableHour) => (availableHour % 12 || 12) === value
        );

        return { value, hour, disabled: hour === undefined };
    });
    const minuteClockChoices = Array.from({ length: 12 }, (_, index) => {
        const value = index * SCHEDULE_TIME_INTERVAL;
        const isAvailable = availableScheduleTimes.some(
            (slot) => slot.hour === selectedPickerHour && slot.minute === value
        );

        return { value, disabled: !isAvailable };
    });
    const activeClockValue =
        timePickerStage === "hour" ? selectedPickerHour12 : selectedPickerMinute;
    const clockHandRotation =
        timePickerStage === "hour"
            ? (selectedPickerHour % 12) * 30
            : selectedPickerMinute * 6;

    const getCurrentScheduleTimes = () => {
        const now = new Date();
        setCurrentTime(now);
        return getAvailableScheduleTimes(dateValue, now);
    };

    const selectCalendarDate = (day) => {
        if (!day) {
            return;
        }

        const year = calendarMonth.getFullYear();
        const month = String(calendarMonth.getMonth() + 1).padStart(2, "0");
        const selectedDateValue = `${year}-${month}-${String(day).padStart(2, "0")}`;
        const now = new Date();
        const availableTimes = getAvailableScheduleTimes(selectedDateValue, now);

        setCurrentTime(now);
        onDateChange(selectedDateValue);
        onTimeChange(
            availableTimes.some(({ value }) => value === timeValue)
                ? timeValue
                : availableTimes[0]?.value || "10:00"
        );
        setShowDatePicker(false);
    };

    const selectScheduleHour = (hour12) => {
        const availableTimes = getCurrentScheduleTimes();
        const hour = availableTimes.find(
            (slot) => (slot.hour % 12 || 12) === hour12
        )?.hour;

        if (hour === undefined) {
            return;
        }

        const options = availableTimes.filter((slot) => slot.hour === hour);
        const matchingTime = options.find(
            ({ minute }) => minute === selectedPickerMinute
        );
        const nextTime = matchingTime || options[0];

        if (nextTime) {
            setTimePickerValue(nextTime.value);
            setTimePickerStage("minute");
        }
    };

    const selectScheduleMinute = (minute) => {
        const availableTimes = getCurrentScheduleTimes();
        const matchingTime = availableTimes.find(
            (slot) => slot.hour === selectedPickerHour && slot.minute === minute
        );

        if (matchingTime) {
            setTimePickerValue(matchingTime.value);
        } else if (availableTimes[0]) {
            setTimePickerValue(availableTimes[0].value);
        }
    };

    const selectSchedulePeriod = (period) => {
        const availableTimes = getCurrentScheduleTimes();
        const periodTimes = availableTimes.filter(
            ({ hour }) => (hour >= 12 ? "PM" : "AM") === period
        );
        const matchingTime =
            periodTimes.find(
                (slot) =>
                    (slot.hour % 12 || 12) === selectedPickerHour12 &&
                    slot.minute === selectedPickerMinute
            ) ||
            periodTimes.find(
                (slot) => (slot.hour % 12 || 12) === selectedPickerHour12
            );
        const nextTime = matchingTime || periodTimes[0];

        if (nextTime) {
            setTimePickerValue(nextTime.value);
        }
    };

    const toggleDatePicker = () => {
        setShowDatePicker((visible) => !visible);
        setShowTimePicker(false);
    };

    const toggleTimePicker = () => {
        if (showTimePicker) {
            setShowTimePicker(false);
            return;
        }

        const now = new Date();
        const availableTimes = getAvailableScheduleTimes(dateValue, now);
        const initialTime =
            availableTimes.find(({ value }) => value === timeValue) ||
            availableTimes[0];

        setCurrentTime(now);
        if (initialTime) {
            setTimePickerValue(initialTime.value);
        }
        setTimePickerStage("hour");
        setShowTimePicker(true);
        setShowDatePicker(false);
    };

    const confirmTimePicker = () => {
        const availableTimes = getCurrentScheduleTimes();
        const selectedTime =
            availableTimes.find(({ value }) => value === timePickerValue) ||
            availableTimes[0];

        if (!selectedTime) {
            return;
        }

        onTimeChange(selectedTime.value);
        setShowTimePicker(false);
    };

    const todayValue = formatScheduleDateValue(currentTime);

    return (
        <div className="interview-date-time-grid">
            <div className="interview-date-time-group">
                <label
                    className="interview-date-time-label"
                    htmlFor="interview-date-picker-trigger"
                >
                    {dateLabel}
                </label>
                <div className="interview-date-time-field">
                    <button
                        type="button"
                        id="interview-date-picker-trigger"
                        aria-label={dateLabel.replace("*", "").trim()}
                        className={`interview-date-time-trigger ${showDatePicker ? "active" : ""}`}
                        onClick={toggleDatePicker}
                    >
                        <CalendarCheck size={16} />
                        <span>{formatDateLabel(dateValue)}</span>
                    </button>
                    {showDatePicker && (
                        <div className="interview-date-time-calendar-popover">
                            <div className="interview-date-time-calendar-header">
                                <button
                                    type="button"
                                    aria-label="Previous month"
                                    onClick={() =>
                                        setCalendarMonth(
                                            (month) =>
                                                new Date(
                                                    month.getFullYear(),
                                                    month.getMonth() - 1,
                                                    1
                                                )
                                        )
                                    }
                                >
                                    ‹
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
                                    onClick={() =>
                                        setCalendarMonth(
                                            (month) =>
                                                new Date(
                                                    month.getFullYear(),
                                                    month.getMonth() + 1,
                                                    1
                                                )
                                        )
                                    }
                                >
                                    ›
                                </button>
                            </div>
                            <div className="interview-date-time-weekdays">
                                {["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"].map(
                                    (day) => (
                                        <span key={day}>{day}</span>
                                    )
                                )}
                            </div>
                            <div className="interview-date-time-calendar-grid">
                                {getCalendarDays(calendarMonth).map((day, index) => {
                                    const selectedDateValue = day
                                        ? `${calendarMonth.getFullYear()}-${String(
                                              calendarMonth.getMonth() + 1
                                          ).padStart(2, "0")}-${String(day).padStart(2, "0")}`
                                        : "";
                                    const disabled =
                                        Boolean(day) &&
                                        (selectedDateValue < todayValue ||
                                            getAvailableScheduleTimes(
                                                selectedDateValue,
                                                currentTime
                                            ).length === 0);

                                    return (
                                        <button
                                            type="button"
                                            key={`${day || "blank"}-${index}`}
                                            className={
                                                dateValue === selectedDateValue ? "selected" : ""
                                            }
                                            disabled={disabled}
                                            onClick={() => selectCalendarDate(day)}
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

            <div className="interview-date-time-group">
                <label
                    className="interview-date-time-label"
                    htmlFor="interview-time-picker-trigger"
                >
                    {timeLabel}
                </label>
                <div className="interview-date-time-field">
                    <button
                        type="button"
                        id="interview-time-picker-trigger"
                        aria-label={timeLabel.replace("*", "").trim()}
                        className={`interview-date-time-trigger ${showTimePicker ? "active" : ""}`}
                        onClick={toggleTimePicker}
                    >
                        <Clock size={16} />
                        <span>{formatTimeLabel(timeValue)}</span>
                    </button>
                    {showTimePicker && (
                        <div className="interview-date-time-time-popover">
                            <div className="interview-date-time-time-heading">
                                SELECT TIME
                            </div>
                            <div className="interview-date-time-time-selection">
                                <div className="interview-date-time-digital">
                                    <button
                                        type="button"
                                        className={timePickerStage === "hour" ? "active" : ""}
                                        aria-label="Select hour"
                                        onClick={() => setTimePickerStage("hour")}
                                    >
                                        {String(selectedPickerHour12).padStart(2, "0")}
                                    </button>
                                    <span>:</span>
                                    <button
                                        type="button"
                                        className={timePickerStage === "minute" ? "active" : ""}
                                        aria-label="Select minute"
                                        onClick={() => setTimePickerStage("minute")}
                                    >
                                        {String(selectedPickerMinute).padStart(2, "0")}
                                    </button>
                                    <div className="interview-date-time-periods">
                                        {["AM", "PM"].map((period) => (
                                            <button
                                                type="button"
                                                key={period}
                                                className={
                                                    (selectedPickerHour >= 12 ? "PM" : "AM") ===
                                                    period
                                                        ? "active"
                                                        : ""
                                                }
                                                disabled={!availablePeriods.includes(period)}
                                                onClick={() => selectSchedulePeriod(period)}
                                            >
                                                {period}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            </div>
                            <div className="interview-date-time-clock">
                                <div
                                    className="interview-date-time-clock-hand"
                                    style={{ transform: `rotate(${clockHandRotation}deg)` }}
                                />
                                <div className="interview-date-time-clock-center" />
                                {(timePickerStage === "hour"
                                    ? hourClockChoices
                                    : minuteClockChoices
                                ).map((choice, index) => {
                                    const angle =
                                        timePickerStage === "hour"
                                            ? ((choice.value % 12) * 30 - 90) *
                                              (Math.PI / 180)
                                            : (index * 30 - 90) * (Math.PI / 180);
                                    const x = 50 + 39 * Math.cos(angle);
                                    const y = 50 + 39 * Math.sin(angle);
                                    const isSelected = choice.value === activeClockValue;

                                    return (
                                        <button
                                            type="button"
                                            key={choice.value}
                                            className={isSelected ? "selected" : ""}
                                            style={{ left: `${x}%`, top: `${y}%` }}
                                            aria-pressed={isSelected}
                                            disabled={choice.disabled}
                                            onClick={() =>
                                                timePickerStage === "hour"
                                                    ? selectScheduleHour(choice.value)
                                                    : selectScheduleMinute(choice.value)
                                            }
                                        >
                                            {timePickerStage === "hour"
                                                ? choice.value
                                                : String(choice.value).padStart(2, "0")}
                                        </button>
                                    );
                                })}
                            </div>
                            <div className="interview-date-time-range-hint">
                                Future times only · 10:00 AM–8:00 PM
                            </div>
                            <div className="interview-date-time-time-actions">
                                <button
                                    type="button"
                                    className="interview-date-time-cancel"
                                    onClick={() => setShowTimePicker(false)}
                                >
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    className="interview-date-time-confirm"
                                    onClick={confirmTimePicker}
                                >
                                    OK
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
