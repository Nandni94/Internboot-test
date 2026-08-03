const RESULT_HISTORY_API = "../backend/api/get-student-data.php";

if (!isValidSession("student")) {
    sessionStorage.clear();
    window.location.replace("login.html");
}

async function loadResultHistory() {
    const studentId = sessionStorage.getItem("studentId");

    if (!studentId) {
        renderError("Please login again to view your result history.");
        return;
    }

    setText("resultHistoryList", "");
    const list = document.getElementById("resultHistoryList");
    if (list) {
        list.innerHTML = `<div class="history-empty">Loading result history...</div>`;
    }

    try {
        const response = await fetch(`${RESULT_HISTORY_API}?id=${encodeURIComponent(studentId)}`, {
            cache: "no-store"
        });
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Result history PHP Error:", rawText);
            renderError("Server returned an invalid response. Please try again.");
            return;
        }

        if (!data.status) {
            renderError(data.message || "Result history could not be loaded.");
            return;
        }

        renderStudentSummary(data.student || {});
        renderHistoryRows(data.student?.test_history || []);
    } catch (error) {
        console.error("Result history error:", error);
        renderError("Result history load failed. Please check MySQL/Apache and try again.");
    }
}

function renderStudentSummary(student) {
    const name = student.name || "Student";
    const course = student.course || student.question_course || "-";
    const history = Array.isArray(student.test_history) ? student.test_history : [];
    const latest = history[0] || {};
    const latestReviewed = latest.score_visible !== false && latest.evaluation_status === "reviewed";
    const latestStatus = latestReviewed
        ? (latest.result_status || "Reviewed")
        : (student.last_submitted_at ? "Pending Review" : "No Test Yet");

    setText("historyStudentName", name);
    setText("historyCourse", course);
    setText("historyTotalTests", String(student.completed_tests ?? history.length ?? 0));
    setText("historyLatestStatus", latestStatus);
    setText("historyIntro", `${name}, review your submitted weekly assessments and final scores after admin evaluation.`);
}

function renderHistoryRows(history) {
    const list = document.getElementById("resultHistoryList");
    const count = document.getElementById("historyCount");
    const rows = Array.isArray(history) ? history : [];

    if (count) {
        count.innerText = `${rows.length} Test${rows.length === 1 ? "" : "s"}`;
    }

    if (!list) {
        return;
    }

    if (rows.length === 0) {
        list.innerHTML = `<div class="history-empty">No result history yet. Submit your first weekly test to see it here.</div>`;
        return;
    }

    list.innerHTML = rows.map((item, index) => {
        const weekNumber = Number(item.week_number || (index + 1));
        const reviewed = item.score_visible !== false && item.evaluation_status === "reviewed";
        const resultStatus = reviewed ? (item.result_status || "Reviewed") : "Pending Review";
        const statusClass = reviewed
            ? `reviewed ${String(resultStatus).toLowerCase() === "pass" ? "pass" : "fail"}`
            : "";
        const scoreText = reviewed ? `${item.obtained_marks ?? 0}/${item.total_marks ?? 0}` : "-";
        const percentageText = reviewed ? `${normalizePercentage(item.score_percentage ?? 0)}%` : "-";
        const accuracyText = reviewed
            ? `${item.correct_answers ?? 0} Correct / ${item.wrong_answers ?? 0} Wrong`
            : "Available after review";

        return `
            <article class="history-row">
                <div class="history-main-cell">
                    <strong>Week ${weekNumber} - ${escapeHtml(item.course || "Course Assessment")}</strong>
                    <span>${escapeHtml(formatDisplayDate(item.submitted_at))}</span>
                </div>
                <div class="history-stat">
                    <strong>${escapeHtml(scoreText)}</strong>
                    <span>Score</span>
                </div>
                <div class="history-stat">
                    <strong>${escapeHtml(percentageText)}</strong>
                    <span>Percentage</span>
                </div>
                <div class="history-stat">
                    <strong>${escapeHtml(accuracyText)}</strong>
                    <span>Accuracy</span>
                </div>
                <span class="history-status ${statusClass}">${escapeHtml(resultStatus)}</span>
            </article>
        `;
    }).join("");
}

function renderError(message) {
    const list = document.getElementById("resultHistoryList");

    if (list) {
        list.innerHTML = `<div class="history-empty">${escapeHtml(message)}</div>`;
    }
}

function setText(id, value) {
    const element = document.getElementById(id);

    if (element) {
        element.innerText = value;
    }
}

function normalizePercentage(value) {
    return Math.max(0, Math.min(100, Number(value) || 0));
}

function formatDisplayDate(value) {
    if (!value) {
        return "Submitted date unavailable";
    }

    const date = new Date(String(value).replace(" ", "T"));

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleDateString("en-IN", {
        day: "2-digit",
        month: "short",
        year: "numeric"
    });
}

function escapeHtml(value) {
    return String(value ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function isValidSession(requiredRole) {
    const token = sessionStorage.getItem("authToken");
    const role = sessionStorage.getItem("authRole");

    if (!token || role !== requiredRole) {
        return false;
    }

    try {
        const payload = JSON.parse(atob(token.split(".")[1].replace(/-/g, "+").replace(/_/g, "/")));
        return !payload.exp || payload.exp * 1000 > Date.now();
    } catch (error) {
        return false;
    }
}

function logout() {
    sessionStorage.clear();
    window.location.href = "index.html";
}

window.loadResultHistory = loadResultHistory;
window.logout = logout;

loadResultHistory();
