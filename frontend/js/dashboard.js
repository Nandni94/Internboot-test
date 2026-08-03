// ==========================
// STUDENT DASHBOARD
// ==========================

if (isAdminPage() && !isValidSession("admin")) {
    sessionStorage.clear();
    window.location.replace("login.html");
}

function isAdminPage() {
    return Boolean(
        document.getElementById("totalStudents") ||
        document.getElementById("adminStudentsPage") ||
        document.getElementById("adminNotificationsPage") ||
        document.getElementById("adminExtraTimeRequestsPage") ||        document.getElementById("adminReportsPage") ||
        document.getElementById("weeklyPerformanceChart") ||
        document.getElementById("resultTableBody")
    );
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

async function getStudentData() {

    if (!document.getElementById("studentName")) {
        return;
    }

    try {

        const studentId = sessionStorage.getItem("studentId");

        if (!studentId) {
            document.getElementById("studentName").innerText = "Welcome Student";
            document.getElementById("studentEmail").innerText = "Please login again";
            document.getElementById("studentCourse").innerText = "-";
            document.getElementById("studentProgress").innerText = "0% Completed";
            return;
        }

        const response = await fetch(
            `../backend/api/get-student-data.php?id=${studentId}`
        );

        const rawText = await response.text();

        let data;
        try {
            data = JSON.parse(rawText);
        } catch (e) {
            console.error("PHP Error:", rawText);
            return;
        }

        if (data.status) {

            // ÃƒÆ’Ã‚Â¢Ãƒâ€¦Ã¢â‚¬Å“ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¦ data.data ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ data.student (PHP yahi return karta hai)
            document.getElementById("studentName").innerText =
                `Welcome, ${data.student.name}`;

            document.getElementById("studentEmail").innerText =
                data.student.email;

            document.getElementById("studentCourse").innerText =
                data.student.course;

            // ÃƒÆ’Ã‚Â¢Ãƒâ€¦Ã¢â‚¬Å“ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¦ progress null ho sakta hai, default 0 rakho
            const progress = data.student.progress ?? 0;
            document.getElementById("studentProgress").innerText =
                progress + "% Completed";
        }

    } catch (error) {
        console.log("Student Error:", error);
    }
}

async function startTest() {

    const panel = document.getElementById("testPanel");
    const list = document.getElementById("questionList");
    const title = document.getElementById("testTitle");
    const count = document.getElementById("questionCount");
    const submitButton = document.getElementById("submitTestBtn");

    if (!panel || !list) {
        return;
    }

    panel.style.display = "block";
    list.innerHTML = `<div class="message">Loading questions...</div>`;
    count.innerText = "";
    if (submitButton) {
        submitButton.style.display = "none";
    }

    try {
        const studentId = sessionStorage.getItem("studentId");

        if (!studentId) {
            list.innerHTML = `<div class="message">Please login again. Student course ke according questions load honge.</div>`;
            return;
        }

        const response = await fetch(
            `../backend/api/get-test-questions.php?student_id=${encodeURIComponent(studentId)}`
        );

        const rawText = await response.text();
        let data;
        try {
            data = JSON.parse(rawText);
        } catch (e) {
            console.error("Questions PHP Error:", rawText);
            list.innerHTML = `<div class="message">Server ne invalid response diya. Console check karein.</div>`;
            return;
        }

        if (!data.status) {
            list.innerHTML = `<div class="message">${data.message || "Questions load nahi ho paye."}</div>`;
            return;
        }

        title.innerText = `${data.course} Test Questions`;
        count.innerText = `${data.questions.length} Questions`;

        if (data.questions.length === 0) {
            list.innerHTML = `<div class="message">Is course ke liye abhi questions nahi mile.</div>`;
            return;
        }

        list.innerHTML = renderQuestionGroups(data.questions);
        if (submitButton) {
            submitButton.style.display = "inline-block";
        }

    } catch (error) {
        console.log("Question Error:", error);
        list.innerHTML = `<div class="message">Questions request failed: ${error.message}</div>`;
    }
}

async function submitTest() {
    const submitButton = document.getElementById("submitTestBtn");
    const answers = {};
    const studentId = sessionStorage.getItem("studentId");
    let reloadAfterSubmit = false;

    if (!studentId) {
        alert("Please login again before submitting the test.");
        return;
    }

    document.querySelectorAll("[data-question-id]").forEach(input => {
        const questionId = input.dataset.questionId;

        if (input.type === "radio") {
            if (input.checked) {
                answers[questionId] = input.value;
            }
            return;
        }

        answers[questionId] = input.value.trim();
    });

    if (Object.keys(answers).length === 0) {
        alert("Please answer at least one question.");
        return;
    }

    if (submitButton) {
        submitButton.disabled = true;
        submitButton.innerText = "Submitting...";
    }

    try {
        const response = await fetch("../backend/api/submit-test.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                student_id: studentId,
                answers
            })
        });

        const rawText = await response.text();

        if (!response.ok) {
            console.error("Submit server response:", rawText);
            alert(`Server error (${response.status}). Console check karein.`);
            return;
        }

        let data;
        try {
            data = JSON.parse(rawText);
        } catch (e) {
            console.error("Submit PHP Error:", rawText);
            alert("Server ne invalid response diya. Console check karein.");
            return;
        }

        if (data.status) {
            alert("Test submitted successfully");
            reloadAfterSubmit = true;
            window.location.replace("studentdashboard.html?v=37");
        } else {
            alert(data.message || "Test submit failed.");
        }

    } catch (error) {
        console.log("Submit Error:", error);
        alert("Submit request failed: " + error.message);
    } finally {
        if (submitButton && !reloadAfterSubmit) {
            submitButton.disabled = false;
            submitButton.innerText = "Submit Test";
        }
    }
}

function renderQuestion(question, index) {
    const type = question.question_type.replace("_", " ");
    const marks = Number(question.marks || 0);

    return `
        <div class="question-card">
            <div class="question-meta">
                <span>Question ${index + 1} - ${type}</span>
                <span>${marks} Mark${marks === 1 ? "" : "s"}</span>
            </div>
            <p class="question-title">${escapeHtml(question.question)}</p>
            ${renderAnswerField(question)}
        </div>
    `;
}

function renderQuestionGroups(questions) {
    const groups = {
        mcq: [],
        fill_blanks: [],
        descriptive: [],
        coding: []
    };

    questions.forEach(question => {
        if (!groups[question.question_type]) {
            groups[question.question_type] = [];
        }
        groups[question.question_type].push(question);
    });

    const labels = {
        mcq: "MCQ Questions",
        fill_blanks: "Fill in the Blanks",
        descriptive: "Descriptive Questions",
        coding: "Coding Questions"
    };

    let questionIndex = 0;

    return Object.keys(groups)
        .filter(type => groups[type].length > 0)
        .map(type => {
            const section = `
                <div class="question-category">
                    <h4>${labels[type] || type}</h4>
                    ${groups[type].map(question => renderQuestion(question, questionIndex++)).join("")}
                </div>
            `;
            return section;
        })
        .join("");
}

function renderAnswerField(question) {
    if (question.question_type === "mcq") {
        const options = [question.option1, question.option2, question.option3, question.option4]
            .filter(option => option && option.trim() !== "");

        return `
            <div class="options">
                ${options.map((option, index) => `
                    <label class="option">
                        <input type="radio" name="question_${question.id}" data-question-id="${question.id}" value="${escapeHtml(option)}">
                        <span>${escapeHtml(option)}</span>
                    </label>
                `).join("")}
            </div>
        `;
    }

    if (question.question_type === "fill_blanks") {
        return `<input class="answer-input" type="text" data-question-id="${question.id}" placeholder="Type your answer">`;
    }

    if (question.question_type === "coding") {
        return `<textarea class="answer-input" rows="8" data-question-id="${question.id}" placeholder="Write your code"></textarea>`;
    }

    return `<textarea class="answer-input" rows="5" data-question-id="${question.id}" placeholder="Write your answer"></textarea>`;
}

function escapeHtml(value) {
    return String(value ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function formatNotificationType(type) {
    const labels = {
        email_notification: "Email Notification",
        dashboard_alert: "Dashboard Alert",
        test_reminder: "Test Reminder",
        result_notification: "Result Notification",
        extension_approval: "Extra Time Approval"
    };

    return labels[type] || escapeHtml(type || "Notification");
}


// ==========================
// ADMIN DASHBOARD
// ==========================

let adminStudents = [];
let filteredAdminStudents = [];
let visibleStudentCount = 5;
const STUDENT_PAGE_SIZE = 5;
let adminQuestions = [];
let visibleQuestionCount = 5;
const QUESTION_PAGE_SIZE = 5;
let adminResults = [];
let filteredResultRows = [];
let visibleResultCount = 5;
const RESULT_PAGE_SIZE = 5;
let hasRenderedAdminData = false;

async function getAdminData() {

    if (!isAdminPage()) {
        return;
    }

    setAdminLoadingState();

    try {

        const response = await fetch(
            "../backend/api/get-admin-data.php",
            {
                cache: "no-store"
            }
        );

        const rawText = await response.text();

        let data;
        try {
            data = JSON.parse(rawText);
        } catch (e) {
            console.error("Admin PHP Error:", rawText);
            return;
        }

        if (data.status) {
            hasRenderedAdminData = true;

            setDashboardText("totalStudents", data.totalStudents ?? 0);
            setDashboardText("pendingReviews", data.pendingReviews ?? 0);
            setDashboardText("completedTests", data.completedTests ?? 0);
            setDashboardText("pendingTests", data.pendingTests ?? 0);

            adminStudents = data.students || [];
            filteredAdminStudents = adminStudents;
            visibleStudentCount = STUDENT_PAGE_SIZE;
            renderRecentStudents();

            safeRenderAdminSection(() => renderCourseOptions(data.courses || []));
            safeRenderAdminSection(() => renderNotificationStudentOptions(data.students || []));
            adminQuestions = data.questions || [];
            visibleQuestionCount = QUESTION_PAGE_SIZE;
            safeRenderAdminSection(() => renderQuestionTable(adminQuestions));
            safeRenderAdminSection(() => renderNotificationTable(data.notifications || []));
            safeRenderAdminSection(() => renderExtensionRequestTable(data.extension_requests || []));            safeRenderAdminSection(() => renderAdminAlerts(data.admin_alerts || [], data.admin_alert_count || 0));
            adminResults = data.results || [];
            safeRenderAdminSection(() => applyResultFilters(true));
            safeRenderAdminSection(() => renderReports(data.reports || {}));
            safeRenderAdminSection(() => loadTestSchedule());
            if (!Array.isArray(data.results)) {
                loadAdminResultsOnly();
            }
        }

    } catch (error) {
        console.log("Admin Error:", error);
        loadAdminResultsOnly();
    }
}

async function loadTestSchedule() {
    if (!document.getElementById("testSchedulePanel")) {
        return;
    }

    try {
        const response = await fetch("../backend/api/get-test-schedule.php", {
            cache: "no-store"
        });
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Schedule PHP Error:", rawText);
            return;
        }

        if (!data.status) {
            setDashboardText("testScheduleCurrentStatus", data.message || "Schedule load failed.");
            return;
        }

        renderTestSchedule(data);
    } catch (error) {
        console.log("Schedule load error:", error);
    }
}

function renderTestSchedule(data) {
    const schedule = data.schedule || {};
    const title = document.getElementById("scheduleTitle");
    const opensAt = document.getElementById("scheduleOpensAt");
    const closesAt = document.getElementById("scheduleClosesAt");
    const isActive = document.getElementById("scheduleIsActive");
    const status = document.getElementById("testScheduleCurrentStatus");

    if (title) {
        title.value = schedule.title || "Weekly Test Window";
    }

    if (opensAt) {
        opensAt.value = toDateTimeLocalValue(schedule.opens_at || "");
    }

    if (closesAt) {
        closesAt.value = toDateTimeLocalValue(schedule.closes_at || "");
    }

    if (isActive) {
        isActive.value = Number(schedule.is_active || 0) === 1 ? "1" : "0";
    }

    if (status) {
        if (!data.configured) {
            status.innerText = "Current status: schedule inactive, test remains open by default.";
        } else if (data.is_open) {
            status.innerText = `Current status: open until ${formatAdminDateTime(schedule.closes_at)}.`;
        } else {
            status.innerText = `Current status: ${data.message || "test window closed."}`;
        }
    }
}

async function saveTestSchedule() {
    const message = document.getElementById("testScheduleMessage");
    const payload = {
        title: document.getElementById("scheduleTitle")?.value.trim() || "Weekly Test Window",
        opens_at: document.getElementById("scheduleOpensAt")?.value || "",
        closes_at: document.getElementById("scheduleClosesAt")?.value || "",
        is_active: document.getElementById("scheduleIsActive")?.value === "1"
    };

    if (message) {
        message.style.color = "red";
        message.innerText = "";
    }

    try {
        const response = await fetch("../backend/api/save-test-schedule.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify(payload)
        });
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Save schedule PHP Error:", rawText);
            if (message) {
                message.innerText = "Invalid server response.";
            }
            return;
        }

        if (!data.status) {
            if (message) {
                message.innerText = data.message || "Schedule save failed.";
            }
            return;
        }

        if (message) {
            message.style.color = "green";
            message.innerText = data.message || "Schedule saved.";
        }

        await loadTestSchedule();
    } catch (error) {
        if (message) {
            message.innerText = "Schedule request failed: " + error.message;
        }
    }
}

function toDateTimeLocalValue(value) {
    if (!value) {
        return "";
    }

    return String(value).replace(" ", "T").slice(0, 16);
}

function formatAdminDateTime(value) {
    if (!value) {
        return "-";
    }

    const date = new Date(String(value).replace(" ", "T"));

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleString("en-IN", {
        day: "2-digit",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit"
    });
}

async function loadAdminResultsOnly() {
    if (!document.getElementById("resultTableBody")) {
        return;
    }

    try {
        const response = await fetch("../backend/api/get-admin-results.php", {
            cache: "no-store"
        });
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Admin results PHP Error:", rawText);
            return;
        }

        if (data.status) {
            adminResults = data.results || [];
            applyResultFilters(true);
        }
    } catch (error) {
        console.log("Admin results error:", error);
    }
}

function renderRecentStudents() {
    const tableBody = document.getElementById("studentTableBody");
    const info = document.getElementById("studentTableInfo");
    const readMoreBtn = document.getElementById("studentReadMoreBtn");

    if (!tableBody) {
        return;
    }

    const visibleStudents = filteredAdminStudents.slice(0, visibleStudentCount);

    if (visibleStudents.length === 0) {
        tableBody.innerHTML = `<tr><td colspan="4">No students found.</td></tr>`;
    } else {
        tableBody.innerHTML = visibleStudents.map(student => `
            <tr>
                <td>${student.id}</td>
                <td>${escapeHtml(student.name || "")}</td>
                <td>${escapeHtml(student.email || "")}</td>
                <td>${escapeHtml(student.course || "")}</td>
            </tr>
        `).join("");
    }

    if (info) {
        info.innerText = `Showing ${visibleStudents.length} of ${filteredAdminStudents.length}`;
    }

    if (readMoreBtn) {
        readMoreBtn.style.display = visibleStudentCount < filteredAdminStudents.length ? "inline-block" : "none";
    }
}

function searchRecentStudents() {
    const nameInput = document.getElementById("studentSearchInput");
    const courseInput = document.getElementById("courseSearchInput");
    const studentQuery = nameInput ? nameInput.value.trim().toLowerCase() : "";
    const courseQuery = courseInput ? courseInput.value.trim().toLowerCase() : "";

    filteredAdminStudents = adminStudents.filter(student => {
        const searchableStudent = [
            student.id,
            student.name,
            student.email,
            student.course
        ].map(value => String(value || "").toLowerCase()).join(" ");
        const course = String(student.course || "").toLowerCase();
        const studentMatches = !studentQuery || searchableStudent.includes(studentQuery);
        const courseMatches = !courseQuery || course.includes(courseQuery);

        return studentMatches && courseMatches;
    });
    visibleStudentCount = STUDENT_PAGE_SIZE;
    renderRecentStudents();
}

function showMoreRecentStudents() {
    visibleStudentCount += STUDENT_PAGE_SIZE;
    renderRecentStudents();
}

function setDashboardText(id, value) {
    const element = document.getElementById(id);

    if (element) {
        element.innerText = value;
    }
}

function safeRenderAdminSection(renderFn) {
    try {
        renderFn();
    } catch (error) {
        console.error("Admin render error:", error);
    }
}

function setAdminLoadingState() {
    if (hasRenderedAdminData) {
        return;
    }

    const loadingRows = [
        ["studentTableBody", 4],
        ["questionTableBody", 5],
        ["extensionRequestTableBody", 7],        ["notificationTableBody", 4],
        ["resultTableBody", 13],
        ["rankingTableBody", 5],
        ["weeklyScoresTableBody", 5]
    ];

    loadingRows.forEach(([id, columns]) => {
        const tableBody = document.getElementById(id);

        if (tableBody && !tableBody.innerHTML.trim()) {
            tableBody.innerHTML = `<tr><td colspan="${columns}">Loading...</td></tr>`;
        }
    });
}

function renderCourseOptions(courses) {
    const courseSelect = document.getElementById("questionCourse");

    if (!courseSelect) {
        return;
    }

    courseSelect.innerHTML = courses.map(course => `
        <option value="${course.id}">${escapeHtml(course.course_name)}</option>
    `).join("");
}

function renderNotificationStudentOptions(students) {
    const studentSelect = document.getElementById("notificationStudent");
    const courseSelect = document.getElementById("notificationCourse");

    if (studentSelect) {
        studentSelect.innerHTML = `
            <option value="">Select student</option>
            ${students.map(student => `
                <option value="${student.id}">${escapeHtml(student.name)} - ${escapeHtml(student.course || "")}</option>
            `).join("")}
        `;
    }

    if (courseSelect) {
        const courses = [...new Set(students.map(student => student.course || "").filter(Boolean))].sort();
        courseSelect.innerHTML = `
            <option value="">Select course</option>
            ${courses.map(course => `<option value="${escapeHtml(course)}">${escapeHtml(course)}</option>`).join("")}
        `;
    }

    toggleNotificationTarget();
}

function toggleNotificationTarget() {
    const targetType = document.getElementById("notificationTargetType")?.value || "all";
    const studentGroup = document.getElementById("notificationStudentGroup");
    const courseGroup = document.getElementById("notificationCourseGroup");

    if (studentGroup) {
        studentGroup.style.display = targetType === "student" ? "block" : "none";
    }

    if (courseGroup) {
        courseGroup.style.display = targetType === "course" ? "block" : "none";
    }
}

function renderQuestionTable(questions) {
    const tableBody = document.getElementById("questionTableBody");
    const readMoreBtn = document.getElementById("questionReadMoreBtn");

    if (!tableBody) {
        return;
    }

    if (questions.length === 0) {
        tableBody.innerHTML = `<tr><td colspan="5">No questions found.</td></tr>`;
        if (readMoreBtn) {
            readMoreBtn.style.display = "none";
        }
        return;
    }

    const visibleQuestions = questions.slice(0, visibleQuestionCount);

    tableBody.innerHTML = visibleQuestions.map(question => `
        <tr>
            <td>${question.id}</td>
            <td>${escapeHtml(question.course_name || "")}</td>
            <td>${escapeHtml(question.question_type || "")}</td>
            <td>${escapeHtml(question.question || "")}</td>
            <td>${question.marks}</td>
        </tr>
    `).join("");

    if (readMoreBtn) {
        readMoreBtn.style.display = visibleQuestionCount < questions.length ? "inline-block" : "none";
    }
}

function showMoreQuestions() {
    visibleQuestionCount += QUESTION_PAGE_SIZE;
    renderQuestionTable(adminQuestions);
}

function renderResultTable(results) {
    const tableBody = document.getElementById("resultTableBody");
    const readMoreBtn = document.getElementById("resultSeeMoreBtn");
    const visibleInfo = document.getElementById("resultVisibleInfo");

    if (!tableBody) {
        return;
    }

    if (results.length === 0) {
        const emptyMessage = adminResults.length > 0 ? "No results match your search." : "No submitted results found.";
        tableBody.innerHTML = `<tr><td colspan="13">${emptyMessage}</td></tr>`;
        if (visibleInfo) {
            visibleInfo.innerText = emptyMessage;
        }
        if (readMoreBtn) {
            readMoreBtn.style.display = "none";
        }
        return;
    }

    const visibleResults = results.slice(0, visibleResultCount);
    const visibleTotal = visibleResults.length;

    tableBody.innerHTML = visibleResults.map(result => {
        const isReviewed = String(result.evaluation_status || "").toLowerCase() === "reviewed";
        const reviewStatus = isReviewed
            ? renderEvaluationBadge(result.evaluation_status)
            : `<button class="status-badge pending review-status-action" type="button" onclick="openManualReview(${result.id})">Pending - Review</button>`;
        const actionLabel = isReviewed ? "View Review" : "Review Now";

        return `
            <tr>
                <td>${escapeHtml(result.name || "")}</td>
                <td>${escapeHtml(result.email || "")}</td>
                <td>${escapeHtml(result.course_name || "")}</td>
                <td>${isReviewed ? `${result.obtained_marks}/${result.total_marks}` : ""}</td>
                <td>${isReviewed ? `${result.percentage}%` : ""}</td>
                <td>${isReviewed ? renderStatusBadge(result.result_status) : ""}</td>
                <td>${isReviewed ? `${result.correct_answers || 0}/${result.total_questions || 0}` : ""}</td>
                <td>${isReviewed ? `${result.correct_percentage || 0}%` : ""}</td>
                <td>${isReviewed ? `${result.wrong_answers || 0}/${result.total_questions || 0}` : ""}</td>
                <td>${isReviewed ? `${result.wrong_percentage || 0}%` : ""}</td>
                <td>${reviewStatus}</td>
                <td><button class="primary-btn table-action-btn" type="button" onclick="openManualReview(${result.id})">${actionLabel}</button></td>
                <td>${escapeHtml(result.submitted_at || "")}</td>
            </tr>
        `;
    }).join("");

    if (visibleInfo) {
        visibleInfo.innerText = `Showing ${visibleTotal} of ${results.length} result${results.length === 1 ? "" : "s"}`;
    }

    if (readMoreBtn) {
        readMoreBtn.style.display = "inline-flex";
        readMoreBtn.disabled = visibleTotal >= results.length;
        readMoreBtn.innerText = visibleTotal >= results.length ? "No More Results" : "See More";
    }
}

function showMoreResults() {
    visibleResultCount += RESULT_PAGE_SIZE;
    renderResultTable(filteredResultRows);
}

function applyResultFilters(resetVisible) {
    const nameInput = document.getElementById("resultNameSearchInput");
    const courseInput = document.getElementById("resultCourseSearchInput");
    const nameQuery = nameInput ? nameInput.value.trim().toLowerCase() : "";
    const courseQuery = courseInput ? courseInput.value.trim().toLowerCase() : "";

    filteredResultRows = adminResults.filter(result => {
        const name = [
            result.name,
            result.email
        ].map(value => String(value || "").toLowerCase()).join(" ");
        const course = [
            result.course_name,
            result.course
        ].map(value => String(value || "").toLowerCase()).join(" ");
        const nameMatches = !nameQuery || name.includes(nameQuery);
        const courseMatches = !courseQuery || course.includes(courseQuery);

        return nameMatches && courseMatches;
    });

    if (resetVisible) {
        visibleResultCount = RESULT_PAGE_SIZE;
    }

    renderResultTable(filteredResultRows);
}

function filterResultTable() {
    applyResultFilters(true);
}

function bindResultSearchInputs() {
    const inputs = [
        document.getElementById("resultNameSearchInput"),
        document.getElementById("resultCourseSearchInput")
    ].filter(Boolean);

    inputs.forEach(input => {
        input.addEventListener("input", filterResultTable);
        input.addEventListener("change", filterResultTable);
        input.addEventListener("search", filterResultTable);
    });
}

let activeReviewResultId = null;

async function openManualReview(resultId) {
    const panel = document.getElementById("manualReviewPanel");
    const body = document.getElementById("manualReviewBody");
    const title = document.getElementById("manualReviewTitle");
    const messageEl = document.getElementById("manualReviewMessage");
    const saveButton = document.getElementById("saveManualEvaluationBtn");

    if (!panel || !body) {
        return;
    }

    activeReviewResultId = resultId;
    panel.classList.add("active");
    body.innerHTML = `<div class="message">Loading answers...</div>`;
    if (saveButton) {
        saveButton.disabled = true;
    }
    if (messageEl) {
        messageEl.innerText = "";
    }
    panel.scrollIntoView({ behavior: "smooth", block: "start" });

    try {
        const response = await fetch(`../backend/api/get-result-detail.php?result_id=${encodeURIComponent(resultId)}`);
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Result detail PHP Error:", rawText);
            body.innerHTML = `<div class="message">Server ne invalid response diya.</div>`;
            return;
        }

        if (!data.status) {
            body.innerHTML = `<div class="message">${escapeHtml(data.message || "Result load failed.")}</div>`;
            return;
        }

        if (title) {
            title.innerText = `Manual Evaluation - ${data.result.name || "Student"} (${data.result.course_name || ""})`;
        }

        body.innerHTML = data.questions.map((question, index) => renderReviewQuestion(question, index)).join("");
        bindManualEvaluationValidation();
    } catch (error) {
        body.innerHTML = `<div class="message">Request failed: ${escapeHtml(error.message)}</div>`;
    }
}

function renderReviewQuestion(question, index) {
    const type = String(question.question_type || "");
    const needsManual = type === "descriptive" || type === "coding";
    const answer = question.student_answer || "Not answered";
    const autoScore = Number(question.auto_score || 0);
    const maxMarks = Number(question.marks || 0);
    const isCorrect = Number(question.is_correct) === 1 || question.is_correct === true;

    return `
        <div class="review-item">
            <h3>Q${index + 1}. ${escapeHtml(question.question || "")}</h3>
            <p><strong>Type:</strong> ${escapeHtml(type)} | <strong>Marks:</strong> ${question.marks}</p>
            <div class="review-answer">${escapeHtml(answer)}</div>
            ${needsManual ? `
                <label>Marks awarded</label>
                <input class="manual-score-input" type="number" min="0" max="${question.marks}" step="0.5" data-question-id="${question.id}" value="${question.manual_score ?? ""}" placeholder="0 to ${question.marks}" required>
            ` : `
                <p><strong>Correct Answer:</strong> ${escapeHtml(question.correct_answer || "-")}</p>
                <div class="auto-check-row">
                    <span class="auto-check-pill ${isCorrect ? "correct" : "wrong"}">${isCorrect ? "Auto Checked: Correct" : "Auto Checked: Wrong"}</span>
                    <span class="auto-check-pill ${isCorrect ? "correct" : "wrong"}">Marks: ${autoScore}/${maxMarks}</span>
                </div>
            `}
        </div>
    `;
}

function bindManualEvaluationValidation() {
    document.querySelectorAll(".manual-score-input").forEach(input => {
        input.addEventListener("input", validateManualEvaluation);
    });

    validateManualEvaluation();
}

function validateManualEvaluation() {
    const saveButton = document.getElementById("saveManualEvaluationBtn");
    const messageEl = document.getElementById("manualReviewMessage");
    const inputs = Array.from(document.querySelectorAll(".manual-score-input"));
    const allChecked = inputs.every(input => {
        const value = input.value.trim();

        if (value === "") {
            return false;
        }

        const numericValue = Number(value);
        const min = Number(input.min || 0);
        const max = Number(input.max || 0);

        return Number.isFinite(numericValue) && numericValue >= min && numericValue <= max;
    });

    if (saveButton) {
        saveButton.disabled = inputs.length > 0 && !allChecked;
    }

    if (messageEl && inputs.length > 0) {
        messageEl.style.color = allChecked ? "green" : "#b45309";
        messageEl.innerText = allChecked
            ? "All manual questions checked. You can save evaluation."
            : "Please enter marks for every descriptive/coding question before saving.";
    }

    return allChecked;
}

async function saveManualEvaluation() {
    if (!activeReviewResultId) {
        return;
    }

    const messageEl = document.getElementById("manualReviewMessage");
    const manualScores = {};
    const manualInputs = Array.from(document.querySelectorAll(".manual-score-input"));

    if (manualInputs.length > 0 && !validateManualEvaluation()) {
        return;
    }

    manualInputs.forEach(input => {
        manualScores[input.dataset.questionId] = Number(input.value || 0);
    });

    try {
        const response = await fetch("../backend/api/save-evaluation.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                result_id: activeReviewResultId,
                manual_scores: manualScores
            })
        });
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Save evaluation PHP Error:", rawText);
            if (messageEl) messageEl.innerText = "Server ne invalid response diya.";
            return;
        }

        if (messageEl) {
            messageEl.style.color = data.status ? "green" : "red";
            messageEl.innerText = data.message || "Evaluation save failed.";
        }

        if (data.status) {
            getAdminData();
            closeManualReview();
        }
    } catch (error) {
        if (messageEl) {
            messageEl.style.color = "red";
            messageEl.innerText = "Request failed: " + error.message;
        }
    }
}

function closeManualReview() {
    const panel = document.getElementById("manualReviewPanel");
    activeReviewResultId = null;
    if (panel) {
        panel.classList.remove("active");
    }
}

function renderNotificationTable(notifications) {
    const tableBody = document.getElementById("notificationTableBody");

    if (!tableBody) {
        return;
    }

    if (notifications.length === 0) {
        tableBody.innerHTML = `<tr><td colspan="4">No notifications sent yet.</td></tr>`;
        return;
    }

    tableBody.innerHTML = notifications.map(notification => `
        <tr>
            <td>${formatNotificationType(notification.notification_type)}</td>
            <td>${escapeHtml(notification.student_name || "All students")}</td>
            <td>${escapeHtml(notification.title || "")}</td>
            <td>${escapeHtml(notification.created_at || "")}</td>
        </tr>
    `).join("");
}

function renderExtensionRequestTable(requests) {
    const tableBody = document.getElementById("extensionRequestTableBody");

    if (!tableBody) {
        return;
    }

    if (requests.length === 0) {
        tableBody.innerHTML = `<tr><td colspan="7">No extra time requests found.</td></tr>`;
        return;
    }

    tableBody.innerHTML = requests.map(request => {
        const status = String(request.status || "pending").toLowerCase();
        const canAct = status === "pending";

        return `
            <tr>
                <td>${escapeHtml(request.name || "")}</td>
                <td>${escapeHtml(request.email || "")}</td>
                <td>${escapeHtml(request.course || "")}</td>
                <td>${escapeHtml(request.requested_until || "-")}</td>
                <td>${escapeHtml(request.reason || "")}</td>
                <td>${renderStatusBadge(status)}</td>
                <td>
                    ${canAct ? `
                        <button class="primary-btn" type="button" onclick="updateExtensionRequest(${request.id}, 'approved')">Approve</button>
                        <button class="primary-btn" type="button" onclick="updateExtensionRequest(${request.id}, 'rejected')">Reject</button>
                    ` : escapeHtml(request.admin_note || "-")}
                </td>
            </tr>
        `;
    }).join("");
}

function renderAdminAlerts(alerts, count) {
    const countEl = document.getElementById("adminAlertCount");
    const popover = document.getElementById("adminAlertPopover");

    if (countEl) {
        countEl.innerText = String(count || 0);
    }

    if (!popover) {
        return;
    }

    if (!alerts.length) {
        popover.innerHTML = `<div class="admin-alert-item"><strong>No pending alerts</strong><span>All caught up.</span></div>`;
        return;
    }

    popover.innerHTML = alerts.map(alert => `
        <button class="admin-alert-item" type="button" onclick="goToAdminAlertSection('${escapeHtml(alert.target || "")}')">
            <strong>${escapeHtml(alert.title || "Alert")} (${Number(alert.count || 0)})</strong>
            <span>${escapeHtml(alert.message || "")}</span>
        </button>
    `).join("");
}

function toggleAdminAlerts() {
    const popover = document.getElementById("adminAlertPopover");
    const button = document.querySelector(".extension-icon-btn");

    if (popover) {
        popover.classList.toggle("open");
    }

    if (button) {
        button.scrollIntoView({ behavior: "smooth", block: "center", inline: "nearest" });
        button.focus({ preventScroll: true });
        button.classList.add("bell-focus-ring");
        setTimeout(() => button.classList.remove("bell-focus-ring"), 1400);
    }
}

function focusAdminAlertIcon() {
    const button = document.querySelector(".extension-icon-btn");
    const popover = document.getElementById("adminAlertPopover");

    if (button) {
        button.scrollIntoView({ behavior: "smooth", block: "center", inline: "nearest" });
        button.focus({ preventScroll: true });
        button.classList.add("bell-focus-ring");
        setTimeout(() => button.classList.remove("bell-focus-ring"), 1400);
    }

    if (popover) {
        popover.classList.add("open");
    }
}

function goToAdminAlertSection(sectionId) {
    const popover = document.getElementById("adminAlertPopover");
    const routes = {
        resultsPanel: "result.html",
        extensionRequestsPanel: "admin-extra-time-requests.html"
    };
    const panel = document.getElementById(sectionId);

    if (popover) {
        popover.classList.remove("open");
    }

    if (panel) {
        panel.scrollIntoView({ behavior: "smooth", block: "start" });
        return;
    }

    if (routes[sectionId]) {
        window.location.href = routes[sectionId];
    }
}

function goToExtensionRequests() {
    window.location.href = "admin-extra-time-requests.html";
}

async function updateExtensionRequest(requestId, status) {
    const adminNote = prompt(status === "approved" ? "Approval note (optional)" : "Rejection reason (optional)") || "";

    try {
        const response = await fetch("../backend/api/update-extension-request.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                request_id: requestId,
                status,
                admin_note: adminNote
            })
        });
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Extra time update PHP Error:", rawText);
            alert("Server ne invalid response diya. Console check karein.");
            return;
        }

        alert(data.message || "Extra time request updated.");

        if (data.status) {
            getAdminData();
        }
    } catch (error) {
        console.log("Extra time update error:", error);
        alert("Request failed: " + error.message);
    }
}

function renderReports(reports) {
    const weeklyPerformance = reports.weekly_performance || [];
    const domainWise = reports.domain_wise || [];
    const batchWise = reports.batch_wise || [];

    drawBarChart("weeklyPerformanceChart", weeklyPerformance.map(item => ({
        label: item.label,
        value: Number(item.average_score || 0)
    })), "Avg score %");

    drawBarChart("domainWiseChart", domainWise.slice(0, 8).map(item => ({
        label: item.domain,
        value: Number(item.average_score || 0)
    })), "Avg score %");

    drawBarChart("batchWiseChart", batchWise.map(item => ({
        label: item.batch,
        value: Number(item.students || 0)
    })), "Students");

    renderRankingTable(reports.candidate_ranking || []);
    renderWeeklyScoresTable(reports.weekly_scores || []);
    renderDashboardReportSummaries(reports);
}

function renderDashboardReportSummaries(reports) {
    renderRankingTableRows("dashboardRankingTableBody", (reports.candidate_ranking || []).slice(0, 5), true);
    renderWeeklyScoresTableRows("dashboardWeeklyScoresTableBody", (reports.weekly_scores || []).slice(0, 5), true);
}

function renderRankingTable(rows) {
    renderRankingTableRows("rankingTableBody", rows, false);
}

function renderRankingTableRows(tableBodyId, rows, compact) {
    const tableBody = document.getElementById(tableBodyId);

    if (!tableBody) {
        return;
    }

    if (rows.length === 0) {
        tableBody.innerHTML = `<tr><td colspan="${compact ? 4 : 5}">No rankings available.</td></tr>`;
        return;
    }

    tableBody.innerHTML = rows.map(row => `
        <tr>
            <td>${row.rank}</td>
            <td>${escapeHtml(row.name || "")}</td>
            ${compact ? "" : `<td>${escapeHtml(row.domain || "")}</td>`}
            <td>${row.score_percentage}%</td>
            <td>${renderStatusBadge(row.result_status)}</td>
        </tr>
    `).join("");
}

function renderWeeklyScoresTable(rows) {
    renderWeeklyScoresTableRows("weeklyScoresTableBody", rows, false);
}

function renderWeeklyScoresTableRows(tableBodyId, rows, compact) {
    const tableBody = document.getElementById(tableBodyId);

    if (!tableBody) {
        return;
    }

    if (rows.length === 0) {
        tableBody.innerHTML = `<tr><td colspan="${compact ? 4 : 5}">No scores in the last 7 days.</td></tr>`;
        return;
    }

    tableBody.innerHTML = rows.map(row => `
        <tr>
            <td>${escapeHtml(row.name || "")}</td>
            ${compact ? "" : `<td>${escapeHtml(row.domain || "")}</td>`}
            <td>${row.score_percentage}%</td>
            <td>${renderStatusBadge(row.result_status)}</td>
            <td>${escapeHtml(row.submitted_at || "")}</td>
        </tr>
    `).join("");
}

function drawBarChart(canvasId, rows, unitLabel) {
    const canvas = document.getElementById(canvasId);

    if (!canvas) {
        return;
    }

    const context = canvas.getContext("2d");
    const width = canvas.width;
    const height = canvas.height;
    const chartArea = {
        left: 58,
        right: 28,
        top: 42,
        bottom: 78
    };
    const chartHeight = height - chartArea.top - chartArea.bottom;
    const chartWidth = width - chartArea.left - chartArea.right;
    const values = rows.map(row => Number(row.value || 0));
    const rawMaxValue = Math.max(1, ...values);
    const isPercentChart = /%|score/i.test(unitLabel || "");
    const maxValue = isPercentChart ? Math.max(100, getNiceChartMax(rawMaxValue)) : getNiceChartMax(rawMaxValue);
    const colors = ["#c7d843", "#69bcc2", "#0f637a", "#ee5b69", "#f6b83b", "#9272aa", "#35aa9f", "#5585c5"];

    context.clearRect(0, 0, width, height);
    context.fillStyle = "#ffffff";
    context.fillRect(0, 0, width, height);

    if (rows.length === 0) {
        drawEmptyChart(context, width, height);
        return;
    }

    context.strokeStyle = "#e2e8f0";
    context.lineWidth = 1;
    context.fillStyle = "#475569";
    context.font = "12px Arial";
    context.textAlign = "right";
    context.textBaseline = "middle";

    const gridLines = 5;
    for (let index = 0; index <= gridLines; index += 1) {
        const ratio = index / gridLines;
        const y = chartArea.top + chartHeight - ratio * chartHeight;
        const label = Math.round(maxValue * ratio);

        context.beginPath();
        context.moveTo(chartArea.left, y);
        context.lineTo(width - chartArea.right, y);
        context.stroke();
        context.fillText(String(label), chartArea.left - 10, y);
    }

    context.strokeStyle = "#94a3b8";
    context.beginPath();
    context.moveTo(chartArea.left, chartArea.top);
    context.lineTo(chartArea.left, chartArea.top + chartHeight);
    context.lineTo(width - chartArea.right, chartArea.top + chartHeight);
    context.stroke();

    const slotWidth = Math.min(chartWidth / rows.length, 128);
    const groupedChartWidth = slotWidth * rows.length;
    const barWidth = Math.max(32, Math.min(82, slotWidth * 0.62));
    const barGap = slotWidth - barWidth;
    const groupStartX = groupedChartWidth < chartWidth
        ? chartArea.left + barGap / 2
        : chartArea.left;
    const labelLimit = Math.max(6, Math.min(14, Math.floor(slotWidth / 7)));

    rows.forEach((row, index) => {
        const value = Number(row.value || 0);
        const barHeight = value > 0 ? Math.max(2, (value / maxValue) * (chartHeight - 10)) : 0;
        const x = groupStartX + index * slotWidth + (slotWidth - barWidth) / 2;
        const y = chartArea.top + chartHeight - barHeight;

        context.fillStyle = colors[index % colors.length];
        context.fillRect(x, y, barWidth, barHeight);

        context.fillStyle = "#1f2d3d";
        context.font = "12px Arial";
        context.textAlign = "center";
        context.textBaseline = "bottom";
        context.fillText(String(Math.round(value * 10) / 10), x + barWidth / 2, Math.max(chartArea.top + 14, y - 7));

        context.fillStyle = "#475569";
        context.font = "12px Arial";
        context.textBaseline = "top";
        context.fillText(shortLabel(formatChartLabel(row.label), labelLimit), x + barWidth / 2, chartArea.top + chartHeight + 14);
    });

    context.fillStyle = "#334155";
    context.font = "13px Arial";
    context.textAlign = "left";
    context.textBaseline = "top";
    context.fillText(unitLabel, chartArea.left, 16);
}

function drawPieChart(canvasId, rows) {
    const canvas = document.getElementById(canvasId);

    if (!canvas) {
        return;
    }

    const context = canvas.getContext("2d");
    const width = canvas.width;
    const height = canvas.height;
    const total = rows.reduce((sum, row) => sum + Number(row.value || 0), 0);
    const colors = ["#007bff", "#20a39e", "#ff9800", "#e83e8c", "#6f42c1", "#17a2b8"];

    context.clearRect(0, 0, width, height);
    context.fillStyle = "#ffffff";
    context.fillRect(0, 0, width, height);

    if (rows.length === 0 || total === 0) {
        drawEmptyChart(context, width, height);
        return;
    }

    let startAngle = -Math.PI / 2;
    const centerX = 145;
    const centerY = 128;
    const radius = 82;

    rows.forEach((row, index) => {
        const slice = (Number(row.value || 0) / total) * Math.PI * 2;
        context.beginPath();
        context.moveTo(centerX, centerY);
        context.arc(centerX, centerY, radius, startAngle, startAngle + slice);
        context.closePath();
        context.fillStyle = colors[index % colors.length];
        context.fill();
        startAngle += slice;
    });

    rows.forEach((row, index) => {
        const x = 260;
        const y = 58 + index * 28;
        context.fillStyle = colors[index % colors.length];
        context.fillRect(x, y - 10, 14, 14);
        context.fillStyle = "#333";
        context.font = "13px Arial";
        context.textAlign = "left";
        context.fillText(`${shortLabel(row.label, 24)} (${row.value})`, x + 22, y + 2);
    });
}

function drawEmptyChart(context, width, height) {
    context.fillStyle = "#667085";
    context.font = "14px Arial";
    context.textAlign = "center";
    context.fillText("No report data available", width / 2, height / 2);
}

function getNiceChartMax(value) {
    const rawValue = Math.max(1, Number(value || 1));
    const magnitude = Math.pow(10, Math.floor(Math.log10(rawValue)));
    const normalized = rawValue / magnitude;
    const niceNormalized = normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10;

    return niceNormalized * magnitude;
}

function formatChartLabel(value) {
    const label = String(value || "");
    const weekDate = label.match(/^Week of\s+(\d{4})-(\d{2})-(\d{2})$/i);

    if (weekDate) {
        const months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
        const monthIndex = Number(weekDate[2]) - 1;
        const month = months[monthIndex] || weekDate[2];

        return `${month} ${Number(weekDate[3])}`;
    }

    return label;
}

function shortLabel(value, limit = 14) {
    const label = String(value || "");

    if (label.length <= limit) {
        return label;
    }

    return `${label.slice(0, limit - 1)}...`;
}

function renderStatusBadge(status) {
    const rawStatus = String(status || "fail").toLowerCase();
    const normalizedStatus = rawStatus === "pass" || rawStatus === "approved"
        ? "Pass"
        : rawStatus === "pending"
            ? "Pending"
            : "Fail";
    const className = normalizedStatus === "Pass" ? "pass" : normalizedStatus === "Pending" ? "pending" : "fail";

    return `<span class="status-badge ${className}">${normalizedStatus}</span>`;
}

function renderEvaluationBadge(status) {
    const normalizedStatus = String(status || "completed").toLowerCase();
    const label = normalizedStatus === "pending" ? "Pending" : normalizedStatus === "reviewed" ? "Reviewed" : "Auto";
    const className = normalizedStatus === "pending" ? "pending" : "pass";

    return `<span class="status-badge ${className}">${label}</span>`;
}

async function sendNotification() {
    const messageEl = document.getElementById("notificationMessageStatus");
    const targetType = document.getElementById("notificationTargetType").value;
    const payload = {
        target_type: targetType,
        student_id: document.getElementById("notificationStudent").value,
        course: document.getElementById("notificationCourse").value,
        notification_type: document.getElementById("notificationType").value,
        title: document.getElementById("notificationTitle").value.trim(),
        message: document.getElementById("notificationMessage").value.trim(),
        action_url: document.getElementById("notificationActionUrl").value.trim()
    };

    messageEl.style.color = "red";
    messageEl.innerText = "";

    if (!payload.notification_type || !payload.title || !payload.message) {
        messageEl.innerText = "Please fill type, title and message.";
        return;
    }

    if (targetType === "student" && !payload.student_id) {
        messageEl.innerText = "Please select a student.";
        return;
    }

    if (targetType === "course" && !payload.course) {
        messageEl.innerText = "Please select a course.";
        return;
    }

    try {
        const response = await fetch("../backend/api/send-notification.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify(payload)
        });
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (e) {
            console.error("Notification PHP Error:", rawText);
            messageEl.innerText = "The server returned an invalid response. Please check the browser console.";
            return;
        }

        messageEl.style.color = data.status ? "green" : "red";
        messageEl.innerText = data.message || "Notification send failed.";

        if (data.status) {
            document.getElementById("notificationTitle").value = "";
            document.getElementById("notificationMessage").value = "";
            document.getElementById("notificationActionUrl").value = "";
            document.getElementById("notificationTargetType").value = "all";
            document.getElementById("notificationStudent").value = "";
            document.getElementById("notificationCourse").value = "";
            toggleNotificationTarget();
            getAdminData();
        }
    } catch (error) {
        console.log("Notification Error:", error);
        messageEl.innerText = "Request failed: " + error.message;
    }
}

async function addQuestion() {
    const messageEl = document.getElementById("questionMessage");
    const payload = {
        course_id: document.getElementById("questionCourse").value,
        question_type: document.getElementById("questionType").value,
        question: document.getElementById("questionText").value.trim(),
        option1: document.getElementById("option1").value.trim(),
        option2: document.getElementById("option2").value.trim(),
        option3: document.getElementById("option3").value.trim(),
        option4: document.getElementById("option4").value.trim(),
        correct_answer: document.getElementById("correctAnswer").value.trim(),
        marks: document.getElementById("questionMarks").value
    };

    messageEl.style.color = "red";
    messageEl.innerText = "";

    if (!payload.course_id || !payload.question_type || !payload.question || !payload.marks) {
        messageEl.innerText = "Please fill course, type, question and marks.";
        return;
    }

    try {
        const response = await fetch("../backend/api/add-question.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify(payload)
        });

        const rawText = await response.text();
        let data;
        try {
            data = JSON.parse(rawText);
        } catch (e) {
            console.error("Add Question PHP Error:", rawText);
            messageEl.innerText = "Server ne invalid response diya. Console check karein.";
            return;
        }

        messageEl.style.color = data.status ? "green" : "red";
        messageEl.innerText = data.message || "Question add failed.";

        if (data.status) {
            document.getElementById("questionText").value = "";
            document.getElementById("option1").value = "";
            document.getElementById("option2").value = "";
            document.getElementById("option3").value = "";
            document.getElementById("option4").value = "";
            document.getElementById("correctAnswer").value = "";
            document.getElementById("questionMarks").value = "1";
            getAdminData();
        }

    } catch (error) {
        console.log("Add Question Error:", error);
        messageEl.innerText = "Request failed: " + error.message;
    }
}

// ==========================
// LOGOUT
// ==========================

function logout(page) {
    sessionStorage.clear();
    window.location.href = page || "index.html";
}

window.startTest = startTest;
window.submitTest = submitTest;
window.addQuestion = addQuestion;
window.sendNotification = sendNotification;
window.toggleNotificationTarget = toggleNotificationTarget;
window.updateExtensionRequest = updateExtensionRequest;window.goToExtensionRequests = goToExtensionRequests;
window.toggleAdminAlerts = toggleAdminAlerts;
window.focusAdminAlertIcon = focusAdminAlertIcon;
window.goToAdminAlertSection = goToAdminAlertSection;
window.filterStudentsTable = searchRecentStudents;
window.searchRecentStudents = searchRecentStudents;
window.showMoreRecentStudents = showMoreRecentStudents;
window.showMoreQuestions = showMoreQuestions;
window.showMoreResults = showMoreResults;
window.filterResultTable = filterResultTable;
window.openManualReview = openManualReview;
window.saveManualEvaluation = saveManualEvaluation;
window.closeManualReview = closeManualReview;
window.logout = logout;


// ==========================
// RUN FUNCTIONS
// ==========================

getStudentData();
bindResultSearchInputs();
getAdminData();




