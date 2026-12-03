"use strict";
const verifyButton = document.getElementById("verifyEmailButton");
const resendButton = document.getElementById("resendButton");
const codeInput = document.getElementById("verificationCode");
const verificationMessage = document.getElementById("verificationMessage");
let verificationFinished = false;

async function verificationRequest(path, body) {
    const response = await fetch(path, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(body)
    });
    const data = await response.json();
    if (!response.ok || data.success !== true) {
        throw new Error(data.message || "Please try again later.");
    }
    return data;
}

codeInput.addEventListener("input", () => {
    codeInput.value = codeInput.value.replace(/\D/g, "").slice(0, 6);
});

document.getElementById("verifyCodeForm").addEventListener("submit", async (event) => {
    event.preventDefault();
    if (verificationFinished) return;
    const code = codeInput.value.trim();
    if (!/^[0-9]{6}$/.test(code)) {
        verificationMessage.textContent = "Enter the 6-digit code from your email.";
        codeInput.focus();
        return;
    }
    verifyButton.disabled = true;
    resendButton.disabled = true;
    try {
        const data = await verificationRequest("/api/verify-email", { code });
        verificationFinished = true;
        codeInput.value = "";
        verificationMessage.textContent = data.message;
        verifyButton.textContent = "Account created";
        window.location.href = "/html/map.html";
    } catch (error) {
        verificationMessage.textContent = error.message || "Could not verify your code. Please try again.";
    } finally {
        verifyButton.disabled = verificationFinished;
        resendButton.disabled = verificationFinished;
    }
});

resendButton.addEventListener("click", async () => {
    if (verificationFinished) return;
    const message = document.getElementById("resendMessage");
    resendButton.disabled = true;
    verifyButton.disabled = true;
    message.textContent = "Requesting another code…";
    try {
        // The backend selects the pending email from this browser's session.
        // No client-supplied email, password or user ID is accepted here.
        const data = await verificationRequest("/api/resend-verification", {});
        codeInput.value = "";
        message.textContent = data.message;
    } catch (error) {
        message.textContent = error.message || "Could not request another code. Please try again.";
    } finally {
        resendButton.disabled = verificationFinished;
        verifyButton.disabled = verificationFinished;
    }
});
