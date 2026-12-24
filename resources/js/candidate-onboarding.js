import sweetAlert from "./utils/sweetAlert";

const validationErrorsElement = document.querySelector("#candidate-validation-errors");
const validationErrors = validationErrorsElement
    ? JSON.parse(validationErrorsElement.textContent || "[]")
    : [];

if (validationErrors.length > 0) {
    sweetAlert.error(validationErrors.join("\n"), {
        title: "Please correct the form",
    });
}

const onboardingForm = document.querySelector("[data-candidate-onboarding]");

if (onboardingForm) {
    const identityDocument = onboardingForm.querySelector("#identity_document");
    const panDocument = onboardingForm.querySelector("#pan_document");
    const aadhaarName = onboardingForm.querySelector("#aadhaar_name");
    const aadhaarLastFour = onboardingForm.querySelector("#aadhaar_last_four");
    const aadhaarNumberDisplay = onboardingForm.querySelector("#aadhaar_number_display");
    const aadhaarScanBadge = onboardingForm.querySelector("#aadhaar-scan-badge");
    const ocrProof = onboardingForm.querySelector("#aadhaar_ocr_proof");
    const ocrStatus = onboardingForm.querySelector("#aadhaar-ocr-status");
    const manualReviewOption = onboardingForm.querySelector("#aadhaar-manual-review-option");
    const manualReviewRequested = onboardingForm.querySelector("#aadhaar_manual_review_requested");
    const panName = onboardingForm.querySelector("#pan_name");
    const panNumber = onboardingForm.querySelector("#pan_number");
    const panScanBadge = onboardingForm.querySelector("#pan-scan-badge");
    const panOcrProof = onboardingForm.querySelector("#pan_ocr_proof");
    const panOcrStatus = onboardingForm.querySelector("#pan-ocr-status");
    const panManualReviewOption = onboardingForm.querySelector("#pan-manual-review-option");
    const panManualReviewRequested = onboardingForm.querySelector("#pan_manual_review_requested");
    const bankStatementPassword = onboardingForm.querySelector("#bank_statement_pdf_password");
    const bankStatementPasswordToggle = onboardingForm.querySelector("#toggle-bank-statement-password");
    const submitButton = onboardingForm.querySelector("#candidate-submit");
    let currentScanId = 0;
    let currentPanScanId = 0;

    const updateSubmitState = () => {
        const aadhaarReady = ocrProof.value
            && (manualReviewOption.hidden || manualReviewRequested.checked);
        const panReady = panOcrProof.value
            && (panManualReviewOption.hidden || panManualReviewRequested.checked);
        submitButton.disabled = !aadhaarReady || !panReady;
    };

    const showScanProgress = (element, message) => {
        element.textContent = message;
        element.hidden = false;
    };

    const showScanAlert = (element, message, type) => {
        element.hidden = true;
        const showAlert = type === "warning" ? sweetAlert.warning : sweetAlert.error;
        showAlert(message, {
            title: type === "warning" ? "Manual review required" : "Document validation error",
        });
    };

    bankStatementPasswordToggle.addEventListener("click", () => {
        const isPasswordVisible = bankStatementPassword.type === "password";
        bankStatementPassword.type = isPasswordVisible ? "text" : "password";
        bankStatementPasswordToggle.setAttribute("aria-label", isPasswordVisible ? "Hide PDF password" : "Show PDF password");
        bankStatementPasswordToggle.setAttribute("aria-pressed", String(isPasswordVisible));
        bankStatementPasswordToggle.querySelector('[data-password-icon="show"]').hidden = isPasswordVisible;
        bankStatementPasswordToggle.querySelector('[data-password-icon="hide"]').hidden = !isPasswordVisible;
    });

    const responseErrorMessage = (result, fallback) => {
        const validationMessages = Object.values(result.errors || {}).flat();

        return validationMessages.length > 0
            ? validationMessages.join("\n")
            : result.message || fallback;
    };

    onboardingForm.addEventListener("submit", (event) => {
        if (onboardingForm.checkValidity()) {
            return;
        }

        event.preventDefault();
        const invalidField = Array.from(onboardingForm.elements).find((field) => (
            field.willValidate && !field.checkValidity()
        ));
        if (!invalidField) {
            return;
        }

        const label = onboardingForm.querySelector(`label[for="${invalidField.id}"]`)?.textContent?.trim();
        sweetAlert.error(
            `${label ? `${label}: ` : ""}${invalidField.validationMessage || "Please complete this required field."}`,
            { title: "Please correct the form" },
        ).then(() => invalidField.focus());
    });

    identityDocument.addEventListener("change", async () => {
        const scanId = ++currentScanId;
        const file = identityDocument.files?.[0];
        aadhaarName.value = "";
        aadhaarLastFour.value = "";
        aadhaarNumberDisplay.value = "";
        aadhaarScanBadge.hidden = true;
        ocrProof.value = "";
        manualReviewRequested.checked = false;
        manualReviewOption.hidden = true;
        submitButton.disabled = true;
        ocrStatus.hidden = true;

        if (!file) {
            return;
        }

        showScanProgress(ocrStatus, "Scanning Aadhaar document…");

        const formData = new FormData();
        formData.append("identity_document", file);
        formData.append("_token", onboardingForm.querySelector('input[name="_token"]').value);

        try {
            const response = await fetch(onboardingForm.dataset.aadhaarOcrUrl, {
                method: "POST",
                headers: { Accept: "application/json" },
                body: formData,
                credentials: "same-origin",
            });
            const result = await response.json();

            if (scanId !== currentScanId) {
                return;
            }

            if (response.ok && result.data?.status === "extracted") {
                aadhaarName.value = result.data.name;
                aadhaarLastFour.value = result.data.last_four;
                aadhaarNumberDisplay.value = result.data.masked_number;
                ocrProof.value = result.data.proof;
                ocrStatus.hidden = true;
                aadhaarScanBadge.hidden = false;
                sweetAlert.success("Aadhaar scan completed successfully. Details were extracted from the document.", {
                    title: "Aadhaar scan successful",
                });
            } else if (result.data?.status === "manual_review_required" && result.data.proof) {
                ocrProof.value = result.data.proof;
                manualReviewOption.hidden = false;
                showScanAlert(
                    ocrStatus,
                    result.message || "We could not verify an Aadhaar document. Upload the correct file or request authorized manual review.",
                    "warning",
                );
            } else {
                showScanAlert(
                    ocrStatus,
                    responseErrorMessage(result, "Aadhaar scanning failed. Upload a clearer document."),
                    "error",
                );
            }
        } catch {
            if (scanId !== currentScanId) {
                return;
            }

            showScanAlert(ocrStatus, "Aadhaar scanning failed. Check your connection and upload the document again.", "error");
        }

        if (scanId === currentScanId) {
            updateSubmitState();
        }
    });

    manualReviewRequested.addEventListener("change", updateSubmitState);

    panDocument.addEventListener("change", async () => {
        const scanId = ++currentPanScanId;
        const file = panDocument.files?.[0];
        panName.value = "";
        panNumber.value = "";
        panScanBadge.hidden = true;
        panOcrProof.value = "";
        panManualReviewRequested.checked = false;
        panManualReviewOption.hidden = true;
        submitButton.disabled = true;
        panOcrStatus.hidden = true;

        if (!file) {
            return;
        }

        showScanProgress(panOcrStatus, "Scanning PAN document…");

        const formData = new FormData();
        formData.append("pan_document", file);
        formData.append("_token", onboardingForm.querySelector('input[name="_token"]').value);

        try {
            const response = await fetch(onboardingForm.dataset.panOcrUrl, {
                method: "POST",
                headers: { Accept: "application/json" },
                body: formData,
                credentials: "same-origin",
            });
            const result = await response.json();

            if (scanId !== currentPanScanId) {
                return;
            }

            if (response.ok && result.data?.status === "extracted") {
                panName.value = result.data.name;
                panNumber.value = result.data.number;
                panOcrProof.value = result.data.proof;
                panOcrStatus.hidden = true;
                panScanBadge.hidden = false;
                sweetAlert.success("PAN scan completed successfully. Details were extracted from the document.", {
                    title: "PAN scan successful",
                });
            } else if (result.data?.status === "manual_review_required" && result.data.proof) {
                panOcrProof.value = result.data.proof;
                panManualReviewOption.hidden = false;
                showScanAlert(
                    panOcrStatus,
                    result.message || "We could not verify a PAN document. Upload the correct file or request authorized manual review.",
                    "warning",
                );
            } else {
                showScanAlert(
                    panOcrStatus,
                    responseErrorMessage(result, "PAN scanning failed. Upload a clearer document."),
                    "error",
                );
            }
        } catch {
            if (scanId !== currentPanScanId) {
                return;
            }

            showScanAlert(panOcrStatus, "PAN scanning failed. Check your connection and upload the document again.", "error");
        }

        if (scanId === currentPanScanId) {
            updateSubmitState();
        }
    });

    panManualReviewRequested.addEventListener("change", updateSubmitState);
}
