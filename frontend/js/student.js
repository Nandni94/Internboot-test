// Student dashboard logic

const STUDENT_DASHBOARD_URL = "studentdashboard.html?v=37";
const DEFAULT_TEST_DURATION_SECONDS = 60 * 60;
const EXAM_READY_KEY = "internbootExamReady";
const EXAM_DEADLINE_KEY = "internbootExamDeadline";

if (!isValidSession("student")) {
    sessionStorage.clear();
    window.location.replace("login.html");
}
let loadedQuestions = [];
let loadedCourse = "";
let loadedWeekNumber = 1;
let testDurationSeconds = DEFAULT_TEST_DURATION_SECONDS;
let remainingSeconds = DEFAULT_TEST_DURATION_SECONDS;
let timerInterval = null;
let testDeadlineMs = null;
let autoSubmitStarted = false;
let testStarted = false;
let testAttemptLocked = false;
let testScheduleLocked = false;
let testAttemptLockMessage = "";
let currentQuestionIndex = 0;
let currentStudentBadges = [];
let currentStudentBadgeCourse = "";
const savedAnswers = {};
const reviewQuestionIds = new Set();

function isExamPage() {
    return Boolean(document.body?.classList.contains("exam-body") || document.getElementById("examSidebar"));
}

function isMobileExamLayout() {
    return isExamPage() && window.matchMedia("(max-width: 700px)").matches;
}

function scrollExamSection(target) {
    if (!isMobileExamLayout()) {
        return;
    }

    const element = target === "palette"
        ? document.getElementById("examSidebar")
        : document.getElementById("questionList");

    if (element) {
        setTimeout(() => {
            element.scrollIntoView({ behavior: "smooth", block: "start" });
        }, 80);
    }
}

function scrollQuestionIntoView(questionId) {
    const card = document.getElementById(`questionCard_${questionId}`);

    if (!card) {
        return;
    }

    card.scrollIntoView({ behavior: "smooth", block: "start" });
}

async function getStudentData() {
    const hasDashboard = Boolean(document.getElementById("studentName"));
    const hasBadgePage = Boolean(document.getElementById("studentBadgeList"));

    if (!hasDashboard && !hasBadgePage) {
        return;
    }

    const studentId = sessionStorage.getItem("studentId");

    if (!studentId) {
        if (hasDashboard) {
            document.getElementById("studentName").innerText = "Welcome Student";
            document.getElementById("studentEmail").innerText = "Please login again";
            document.getElementById("studentCourse").innerText = "-";
            document.getElementById("studentProgress").innerText = "Not submitted yet";
            setProgressVisibility(false);
            setText("studentAttempted", "");
            setText("studentScore", "");
            updateResultStatus("");
            setText("studentCorrect", "");
            setText("studentWrong", "");
            renderNotifications([], 0);
        }

        renderStudentBadgeSummary({});
        renderStudentBadges([]);
        return;
    }

    try {
        const response = await fetch(
            `../backend/api/get-student-data.php?id=${encodeURIComponent(studentId)}`
        );
        const rawText = await response.text();

        let data;
        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Student PHP Error:", rawText);
            return;
        }

        if (!data.status) {
            if (hasDashboard) {
                document.getElementById("studentEmail").innerText = data.message || "Student data load nahi hua";
            }

            renderStudentBadgeSummary({});
            renderStudentBadges([]);
            setBadgeMessage(data.message || "Badge data could not be loaded.");
            return;
        }

        if (hasDashboard) {
            const displayName = String(data.student.name || sessionStorage.getItem("studentName") || "Intern").trim();
            document.getElementById("studentName").innerText = `Welcome, ${displayName}`;
            document.getElementById("studentEmail").innerText = data.student.email;
            document.getElementById("studentCourse").innerText = data.student.course;

            const scorePercentage = normalizePercentage(data.student.score_percentage ?? data.student.percentage ?? 0);
            const hasSubmittedResult = Boolean(data.student.last_submitted_at);

            if (data.student.score_visible === false) {
                setProgressVisibility(false);
                document.getElementById("studentProgress").innerText = hasSubmittedResult
                    ? "Result pending review"
                    : "Not submitted yet";
                setText("studentAttempted", "");
                setText("studentScore", "");
                updateResultStatus("");
                setText("studentCorrect", "");
                setText("studentWrong", "");
            } else {
                setProgressVisibility(true);
                document.getElementById("studentProgress").innerText = `${scorePercentage}% Progress`;
                updateProgressPie(scorePercentage);
                setText("studentAttempted", `${data.student.attempted_questions ?? 0}/${data.student.total_questions ?? 0} Questions`);
                setText("studentScore", `${data.student.obtained_marks ?? 0}/${data.student.total_marks ?? 0} (${data.student.score_percentage ?? data.student.percentage ?? 0}%)`);
                updateResultStatus(data.student.result_status || "Fail");
                setText("studentCorrect", `${data.student.correct_answers ?? 0} (${data.student.correct_percentage ?? 0}%)`);
                setText("studentWrong", `${data.student.wrong_answers ?? 0} (${data.student.wrong_percentage ?? 0}%)`);
            }

            getStudentNotifications();
            updateTestAttemptLock(Boolean(data.student.test_attempt_locked || data.student.current_week_submitted), data.student.test_lock_message || "");
            updateTestScheduleLock(data.student.test_schedule || null);
            renderTestHistory(data.student.test_history || []);
        }

        renderStudentBadgeSummary(data.student || {});
        renderStudentBadges(data.student.badges || []);
    } catch (error) {
        console.error("Student Error:", error);
    }
}

function renderTestHistory(history) {
    const list = document.getElementById("testHistoryList");
    const count = document.getElementById("testHistoryCount");

    if (!list) {
        return;
    }

    const rows = Array.isArray(history) ? history : [];

    if (count) {
        count.innerText = `${rows.length} Test${rows.length === 1 ? "" : "s"}`;
    }

    if (rows.length === 0) {
        list.innerHTML = `<div class="history-empty">No previous test history yet.</div>`;
        return;
    }

    list.innerHTML = rows.map((item, index) => {
        const weekNumber = Number(item.week_number || (index + 1));
        const reviewed = item.score_visible !== false && item.evaluation_status === "reviewed";
        const statusText = reviewed ? (item.result_status || "Reviewed") : "Pending Review";
        const scoreText = reviewed
            ? `${item.obtained_marks ?? 0}/${item.total_marks ?? 0}`
            : "-";
        const percentageText = reviewed
            ? `${normalizePercentage(item.score_percentage ?? 0)}%`
            : "-";
        const accuracyText = reviewed
            ? `${item.correct_answers ?? 0} Correct / ${item.wrong_answers ?? 0} Wrong`
            : "Result after admin review";

        return `
            <div class="history-row">
                <div class="history-main">
                    <strong>Week ${weekNumber} - ${escapeHtml(item.course || loadedCourse || "Course")}</strong>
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
                <span class="history-status ${reviewed ? "reviewed" : ""}">${escapeHtml(statusText)}</span>
            </div>
        `;
    }).join("");
}

function renderStudentBadges(badges) {
    const list = document.getElementById("studentBadgeList");
    const count = document.getElementById("studentBadgeCount");

    if (!list) {
        return;
    }

    currentStudentBadges = Array.isArray(badges)
        ? badges.slice().sort((a, b) => {
            const courseCompare = String(a.course || "").localeCompare(String(b.course || ""));
            return courseCompare || Number(a.level || 0) - Number(b.level || 0);
        })
        : [];
    const courseGroups = getStudentBadgeCourseGroups(currentStudentBadges);

    if (count) {
        count.innerText = `${currentStudentBadges.length} Earned`;
    }

    renderStudentBadgeTracks(courseGroups);

    if (currentStudentBadges.length === 0) {
        list.innerHTML = `<div class="badge-empty">A course badge will appear here after the corresponding level is completed.</div>`;
        setBadgeMessage("");
        return;
    }

    list.innerHTML = courseGroups.map(group => `
        <section class="student-badge-course-group" aria-label="${escapeHtml(group.course)} badges">
            <div class="student-badge-course-head">
                <h3>${escapeHtml(group.course)}</h3>
                <span>${group.badges.length}/4 Levels completed</span>
            </div>
            <div class="student-badge-course-grid">
                ${group.badges.map(renderStudentBadgeCard).join("")}
            </div>
        </section>
    `).join("");

    setBadgeMessage("");
}

function renderStudentBadgeCard(badge) {
    const level = getStudentBadgeLevel(badge);
    const resultId = Number(badge.result_id || 0);
    const score = normalizePercentage(badge.score_percentage ?? 0);
    const issuedOn = formatDisplayDate(badge.issued_on);

    return `
        <article class="student-badge-card" id="studentBadgeResult${resultId}">
            ${renderSelectedStudentBadge(badge)}
            <div class="badge-details">
                <h3>Level ${level} Completed</h3>
                <p>${escapeHtml(badge.course || "Course")} - ${score}% - ${escapeHtml(issuedOn)}</p>
                <div class="badge-actions">
                    <button type="button" onclick="downloadStudentBadge(${resultId})">Download</button>
                    <button type="button" onclick="shareStudentBadgeOnLinkedIn(${resultId})">LinkedIn</button>
                    <button type="button" onclick="copyStudentBadgeCaption(${resultId})">Copy Caption</button>
                </div>
            </div>
        </article>
    `;
}

function renderSelectedStudentBadge(badge) {
    const level = getStudentBadgeLevel(badge);
    const course = String(badge.course || "Course");
    const stars = "\u2605".repeat(level);
    const longCourseClass = course.length > 20 ? " is-long" : "";
    const starLabel = `${level} star${level === 1 ? "" : "s"}`;

    return `
        <div class="selected-level-badge"
            role="img"
            aria-label="${escapeHtml(`${course}, Level ${level} completed, ${starLabel}`)}">
            <img src="assets/badges/b${level}.png" alt="" aria-hidden="true">
            <div class="selected-badge-course${longCourseClass}">${escapeHtml(course)}</div>
            <div class="selected-badge-stars" aria-hidden="true">${stars}</div>
            <div class="selected-badge-ribbon-label level">Level ${level}</div>
            <div class="selected-badge-ribbon-label completed">Completed</div>
        </div>
    `;
}

function getStudentBadgeCourseGroups(badges) {
    const groups = new Map();

    badges.forEach(badge => {
        const course = String(badge.course || currentStudentBadgeCourse || "Course");
        const key = course.trim().toLowerCase();

        if (!groups.has(key)) {
            groups.set(key, { course, badges: [] });
        }

        groups.get(key).badges.push(badge);
    });

    return Array.from(groups.values()).map(group => ({
        ...group,
        badges: group.badges.sort((a, b) => getStudentBadgeLevel(a) - getStudentBadgeLevel(b))
    }));
}

function renderStudentBadgeTracks(courseGroups) {
    const trackContainer = document.getElementById("studentBadgeTracks");

    if (!trackContainer) {
        return;
    }

    const groups = courseGroups.length > 0
        ? courseGroups
        : (currentStudentBadgeCourse ? [{ course: currentStudentBadgeCourse, badges: [] }] : []);

    if (groups.length === 0) {
        trackContainer.innerHTML = `<div class="badge-empty">Course progress is not available yet.</div>`;
        return;
    }

    trackContainer.innerHTML = groups.map(group => {
        const earnedLevels = new Set(group.badges.map(getStudentBadgeLevel));
        const levels = [1, 2, 3, 4].map(level => `
            <div class="course-badge-track-level ${earnedLevels.has(level) ? "earned" : ""}">
                <strong>Level ${level}</strong>
                <span>${earnedLevels.has(level) ? "Completed" : "Locked"}</span>
            </div>
        `).join("");

        return `
            <div class="course-badge-track">
                <div class="course-badge-track-head">
                    <strong>${escapeHtml(group.course)}</strong>
                    <span>${earnedLevels.size}/4 Completed</span>
                </div>
                <div class="course-badge-track-levels">${levels}</div>
            </div>
        `;
    }).join("");
}

function renderStudentBadgeSummary(student) {
    const badges = Array.isArray(student.badges) ? student.badges : [];
    const currentLevel = Number(student.current_level || 0);
    const courseGroups = getStudentBadgeCourseGroups(badges);
    const totalAvailableBadges = Math.max(1, courseGroups.length) * 4;

    currentStudentBadgeCourse = student.course || student.question_course || "";

    setText("badgeStudentName", student.name || "Student");
    setText("badgeStudentCourse", currentStudentBadgeCourse || "-");
    setText("badgeCurrentLevel", currentLevel > 0 ? `Level ${currentLevel}` : "No Level Yet");
    setText("badgeTotalEarned", `${badges.length}/${totalAvailableBadges}`);
    setText("badgeIntro", `${student.name || "Student"}, your verified badges appear here after each course level is completed.`);
}

function getStudentBadgeLevel(badge) {
    return Math.max(1, Math.min(4, Number(badge?.level || badge?.week_number || 1)));
}

function findStudentBadge(resultId) {
    return currentStudentBadges.find(badge => Number(badge.result_id || 0) === Number(resultId));
}

async function downloadStudentBadge(resultId) {
    const badge = findStudentBadge(resultId);

    if (!badge) {
        return;
    }

    try {
        const canvas = await createStudentBadgeCanvas(badge);
        downloadStudentBadgeCanvas(canvas, badge);
        setBadgeMessage("Badge downloaded.");
    } catch (error) {
        console.error("Badge Download Error:", error);
        setBadgeMessage("Badge download failed. Please try again.");
    }
}

function getStudentBadgeFileName(badge) {
    const courseSlug = String(badge.course || "course")
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, "-")
        .replace(/^-+|-+$/g, "") || "course";

    return `internboot-${courseSlug}-level-${getStudentBadgeLevel(badge)}-badge.png`;
}

function downloadStudentBadgeCanvas(canvas, badge) {
    const link = document.createElement("a");

    link.href = canvas.toDataURL("image/png");
    link.download = getStudentBadgeFileName(badge);
    document.body.appendChild(link);
    link.click();
    link.remove();
}

async function shareStudentBadgeOnLinkedIn(resultId) {
    const badge = findStudentBadge(resultId);

    if (!badge) {
        return;
    }

    try {
        const canvas = await createStudentBadgeCanvas(badge);
        const caption = buildBadgeCaption(badge);
        const file = await createStudentBadgeFile(canvas, badge);
        await copyBadgeCaptionText(caption);

        let canShareBadgeFile = false;
        try {
            canShareBadgeFile = Boolean(navigator.share && navigator.canShare?.({ files: [file] }));
        } catch (error) {
            canShareBadgeFile = false;
        }

        if (canShareBadgeFile) {
            await navigator.share({
                files: [file],
                title: `InternBoot Level ${getStudentBadgeLevel(badge)} Badge`,
                text: caption
            });
            setBadgeMessage("Badge image shared. Choose LinkedIn if it appears in your share sheet.");
            return;
        }

        downloadStudentBadgeCanvas(canvas, badge);
        window.open("https://www.linkedin.com/feed/", "_blank", "noopener,noreferrer");
        setBadgeMessage("Badge image downloaded and caption copied. Upload the downloaded image in your LinkedIn post.");
    } catch (error) {
        console.error("LinkedIn Badge Share Error:", error);
        setBadgeMessage("Badge image share failed. Please download the badge and upload it to LinkedIn.");
    }
}

async function createStudentBadgeFile(canvas, badge) {
    const blob = await canvasToStudentBadgeBlob(canvas);
    return new File([blob], getStudentBadgeFileName(badge), { type: "image/png" });
}

function canvasToStudentBadgeBlob(canvas) {
    return new Promise((resolve, reject) => {
        canvas.toBlob(blob => {
            if (blob) {
                resolve(blob);
            } else {
                reject(new Error("Badge image could not be created."));
            }
        }, "image/png");
    });
}

async function copyStudentBadgeCaption(resultId) {
    const badge = findStudentBadge(resultId);

    if (!badge) {
        return;
    }

    const copied = await copyBadgeCaptionText(buildBadgeCaption(badge));
    setBadgeMessage(copied ? "Badge caption copied." : "Caption copy failed.");
}

function buildBadgeCaption(badge) {
    const level = getStudentBadgeLevel(badge);
    const score = normalizePercentage(badge.score_percentage ?? 0);
    const course = badge.course || "InternBoot course";

    return `I earned the InternBoot Level ${level} badge after completing Level ${level} in ${course} with ${score}%.`;
}

function getBadgeShareUrl(badge) {
    try {
        const url = new URL(`${window.location.origin}${window.location.pathname}`);
        url.hash = `studentBadgeResult${Number(badge.result_id || 0)}`;
        return url.toString();
    } catch (error) {
        return window.location.href;
    }
}

async function copyBadgeCaptionText(text) {
    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch (error) {
            return fallbackCopyText(text);
        }
    }

    return fallbackCopyText(text);
}

function fallbackCopyText(text) {
    const textarea = document.createElement("textarea");
    textarea.value = text;
    textarea.setAttribute("readonly", "");
    textarea.style.position = "fixed";
    textarea.style.left = "-9999px";
    document.body.appendChild(textarea);
    textarea.select();

    let copied = false;
    try {
        copied = document.execCommand("copy");
    } catch (error) {
        copied = false;
    }

    textarea.remove();
    return copied;
}

function setBadgeMessage(message) {
    setText("studentBadgeMessage", message || "");
}

async function createStudentBadgeCanvas(badge) {
    const canvas = document.createElement("canvas");
    canvas.width = 700;
    canvas.height = 700;
    const ctx = canvas.getContext("2d");
    const level = getStudentBadgeLevel(badge);
    const course = String(badge.course || "Course");
    const badgeImage = await loadStudentBadgeImage(`assets/badges/b${level}.png`);

    if (document.fonts?.ready) {
        await document.fonts.ready;
    }

    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(badgeImage, 0, 0, canvas.width, canvas.height);
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    drawFittedStudentBadgeText(ctx, course, 350, 303, 398, 38, 22, "#111a78");
    drawFittedStudentBadgeText(ctx, "\u2605".repeat(level), 350, 384, 336, 54, 36, "#ff3131");
    drawRotatedStudentBadgeText(ctx, `LEVEL ${level}`, 224, 482, 31, 185);
    drawRotatedStudentBadgeText(ctx, "COMPLETED", 484, 482, -31, 205);

    return canvas;
}

function loadStudentBadgeImage(src) {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = () => reject(new Error(`Could not load badge image: ${src}`));
        image.src = src;
    });
}

function drawFittedStudentBadgeText(ctx, text, x, y, maxWidth, initialSize, minimumSize, color) {
    let fontSize = initialSize;
    const value = String(text || "");

    ctx.save();
    ctx.fillStyle = color;

    do {
        ctx.font = `800 ${fontSize}px Outfit, Arial, sans-serif`;
        fontSize -= 1;
    } while (fontSize >= minimumSize && ctx.measureText(value).width > maxWidth);

    ctx.fillText(value, x, y);
    ctx.restore();
}

function drawRotatedStudentBadgeText(ctx, text, x, y, degrees, maxWidth) {
    ctx.save();
    ctx.translate(x, y);
    ctx.rotate((degrees * Math.PI) / 180);
    ctx.fillStyle = "#ffffff";
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";

    let fontSize = 32;
    do {
        ctx.font = `800 ${fontSize}px Outfit, Arial, sans-serif`;
        fontSize -= 1;
    } while (fontSize >= 20 && ctx.measureText(text).width > maxWidth);

    ctx.fillText(text, 0, 0);
    ctx.restore();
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

function updateTestAttemptLock(isLocked, message = "") {
    testAttemptLocked = Boolean(isLocked);
    testAttemptLockMessage = testAttemptLocked
        ? (message || "You have already submitted this week's test. You will be eligible again in the next Saturday test window.")
        : "";
    updateTestAccessState();
}

function updateTestScheduleLock(scheduleStatus) {
    testScheduleLocked = Boolean(scheduleStatus && scheduleStatus.is_open === false);
    updateTestAccessState(scheduleStatus?.message || "");
}

function updateTestAccessState(scheduleMessage = "") {
    const startButton = document.getElementById("startTestBtn");
    const questionNavButton = document.getElementById("questionNavBtn");
    const message = document.getElementById("testLockMessage");
    const locked = testAttemptLocked || testScheduleLocked;

    if (startButton) {
        startButton.disabled = locked;
        startButton.innerText = "Start Test";
        startButton.style.display = locked ? "none" : "";
    }

    if (questionNavButton) {
        questionNavButton.disabled = locked;
        questionNavButton.style.display = locked ? "none" : "";
    }

    if (message) {
        message.innerText = testAttemptLocked
            ? testAttemptLockMessage
            : testScheduleLocked
                ? scheduleMessage || "Test window is currently closed."
                : "";
        message.style.color = locked ? "#b45309" : "";
    }
}

async function getStudentNotifications() {
    const studentId = sessionStorage.getItem("studentId");

    if (!studentId) {
        renderNotifications([], 0);
        return;
    }

    try {
        const response = await fetch(
            `../backend/api/get-notifications.php?student_id=${encodeURIComponent(studentId)}`,
            { cache: "no-store" }
        );
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Notification PHP Error:", rawText);
            return;
        }

        if (!data.status) {
            renderNotifications([], 0, data.message || "Notifications load nahi hue.");
            return;
        }

        renderNotifications(data.notifications || [], data.unread_count || 0);
    } catch (error) {
        console.error("Notification Error:", error);
    }
}

function renderNotifications(notifications, unreadCount, emptyMessage = "No notifications yet.") {
    const list = document.getElementById("studentNotificationList");
    const badge = document.getElementById("notificationUnreadBadge");
    const unreadText = document.getElementById("notificationUnreadText");

    if (badge) {
        badge.innerText = String(Number(unreadCount) || 0);
    }

    if (unreadText) {
        unreadText.innerText = `${Number(unreadCount) || 0} unread`;
    }

    if (!list) {
        return;
    }

    if (notifications.length === 0) {
        list.innerHTML = `<div class="message">${escapeHtml(emptyMessage)}</div>`;
        return;
    }

    list.innerHTML = notifications.map(notification => {
        const isUnread = Number(notification.is_read) === 0;
        const actionUrl = getSafeActionUrl(notification.action_url);

        return `
            <div class="notification-item ${isUnread ? "unread" : ""}">
                <div class="notification-meta">
                    <span>${formatNotificationType(notification.notification_type)}</span>
                    <span>${escapeHtml(notification.created_at || "")}</span>
                </div>
                <h3>${escapeHtml(notification.title || "")}</h3>
                <p>${escapeHtml(notification.message || "")}</p>
                <div class="notification-actions">
                    ${isUnread ? `<button type="button" onclick="markNotificationRead(${notification.id})">Mark as Read</button>` : ""}
                    ${actionUrl ? `<a href="${escapeHtml(actionUrl)}">Open</a>` : ""}
                </div>
            </div>
        `;
    }).join("");
}

function toggleNotificationPanel() {
    const panel = document.getElementById("notificationPanel");
    const button = document.querySelector(".notification-icon-btn");

    if (!panel) {
        return;
    }

    panel.classList.toggle("open");

    if (button) {
        button.scrollIntoView({ behavior: "smooth", block: "center", inline: "nearest" });
        button.focus({ preventScroll: true });
        button.classList.add("bell-focus-ring");
        setTimeout(() => button.classList.remove("bell-focus-ring"), 1400);
    }
}

function focusNotificationIcon() {
    const button = document.querySelector(".notification-icon-btn");
    const panel = document.getElementById("notificationPanel");

    if (button) {
        button.scrollIntoView({ behavior: "smooth", block: "center", inline: "nearest" });
        button.focus({ preventScroll: true });
        button.classList.add("bell-focus-ring");
        setTimeout(() => button.classList.remove("bell-focus-ring"), 1400);
    }

    if (panel) {
        panel.classList.add("open");
    }
}

document.addEventListener("click", event => {
    const panel = document.getElementById("notificationPanel");
    const button = document.querySelector(".notification-icon-btn");

    if (!panel || !panel.classList.contains("open")) {
        return;
    }

    if (!panel.contains(event.target) && !button?.contains(event.target)) {
        panel.classList.remove("open");
    }
});

async function markNotificationRead(notificationId) {
    const studentId = sessionStorage.getItem("studentId");

    if (!studentId || !notificationId) {
        return;
    }

    try {
        const response = await fetch("../backend/api/mark-notification-read.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                student_id: studentId,
                notification_id: notificationId
            })
        });
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Mark notification PHP Error:", rawText);
            return;
        }

        if (data.status) {
            getStudentNotifications();
        }
    } catch (error) {
        console.error("Mark notification error:", error);
    }
}

async function submitExtensionRequest() {
    const studentId = sessionStorage.getItem("studentId");
    const requestedUntil = document.getElementById("extensionRequestedUntil")?.value || "";
    const reason = document.getElementById("extensionReason")?.value.trim() || "";

    setExtensionMessage("", false);

    if (!studentId) {
        setExtensionMessage("Please login again before submitting request.", false);
        return;
    }

    if (!reason) {
        setExtensionMessage("Please write a reason for extra time.", false);
        return;
    }

    try {
        const response = await fetch("../backend/api/submit-extension-request.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                student_id: studentId,
                request_type: "test_extension",
                requested_until: requestedUntil,
                reason
            })
        });
        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Extra time PHP Error:", rawText);
            setExtensionMessage("Server ne invalid response diya. Console check karein.", false);
            return;
        }

        setExtensionMessage(data.message || "Extra time request failed.", Boolean(data.status));

        if (data.status) {
            document.getElementById("extensionRequestedUntil").value = "";
            document.getElementById("extensionReason").value = "";
        }
    } catch (error) {
        console.error("Extra time request error:", error);
        setExtensionMessage("Request failed: " + error.message, false);
    }
}

function setExtensionMessage(message, success) {
    const messageEl = document.getElementById("extensionRequestMessage");

    if (!messageEl) {
        return;
    }

    messageEl.style.color = success ? "green" : "red";
    messageEl.innerText = message;
}

function setText(id, value) {
    const element = document.getElementById(id);

    if (element) {
        element.innerText = value;
    }
}

function updateResultStatus(status) {
    const element = document.getElementById("studentResultStatus");
    const rawStatus = String(status || "").toLowerCase();
    const normalizedStatus = rawStatus === "pass" ? "Pass" : rawStatus === "pending" ? "Pending" : "Fail";

    if (!element) {
        return;
    }

    if (rawStatus === "") {
        element.innerText = "";
        element.classList.remove("pass", "fail", "pending");
        return;
    }

    element.innerText = normalizedStatus;
    element.classList.toggle("pass", normalizedStatus === "Pass");
    element.classList.toggle("fail", normalizedStatus === "Fail");
    element.classList.toggle("pending", normalizedStatus === "Pending");
}

function updateProgressPie(progress) {
    const numericProgress = normalizePercentage(progress);
    const pie = document.getElementById("studentProgressPie");

    if (pie) {
        pie.style.setProperty("--progress", numericProgress);
    }

    setText("studentProgressValue", `${Math.round(numericProgress)}%`);
}

function setProgressVisibility(isVisible) {
    const pie = document.getElementById("studentProgressPie");

    if (pie) {
        pie.style.display = isVisible ? "" : "none";
    }

    if (!isVisible) {
        setText("studentProgressValue", "");
    }
}

function normalizePercentage(value) {
    return Math.max(0, Math.min(100, Number(value) || 0));
}

async function startTest() {
    const panel = document.getElementById("testPanel");
    const list = document.getElementById("questionList");
    const title = document.getElementById("testTitle");
    const count = document.getElementById("questionCount");
    const instructions = document.getElementById("testInstructions");
    const reviewSummary = document.getElementById("reviewSummary");
    const timer = document.getElementById("testTimer");
    const submitButton = document.getElementById("submitTestBtn");

    if (!panel || !list || !title || !count) {
        return;
    }

    if (testAttemptLocked || testScheduleLocked) {
        panel.style.display = "block";
        list.innerHTML = `<div class="message">${testAttemptLocked ? testAttemptLockMessage : "Test window is currently closed."}</div>`;
        return;
    }

    // ── CHANGED: dashboard pe instruction panel dikhao, exam.html pe directly load karo ──
    if (!isExamPage()) {
        const existingPanel = document.getElementById("dashboardInstructionPanel");
        if (existingPanel) {
            existingPanel.scrollIntoView({ behavior: "smooth", block: "start" });
            return;
        }
        const testSection = document.getElementById("testSection");
        if (!testSection) return;
        const instrPanel = document.createElement("div");
        instrPanel.id = "dashboardInstructionPanel";
        instrPanel.innerHTML = `
            <div class="instruction-panel" style="margin-top:24px;">
                <h4>Test Instructions</h4>
                <ul>
                    <li>Time limit: ${Math.round(DEFAULT_TEST_DURATION_SECONDS / 60)} minutes. Timer starts when exam begins.</li>
                    <li>Before final submission, you can preview all answers and use Back to Test to make changes.</li>
                    <li>Do not refresh or close the page during the test.</li>
                    <li>When time is over, the test will be submitted automatically.</li>
                </ul>
                <div class="instruction-actions">
                    <label>
                        <input type="checkbox" id="dashboardInstructionAgree" onchange="toggleDashboardStart()">
                        I have read the instructions
                    </label>
                    <button class="start-now-btn" id="dashboardStartNowBtn" disabled style="display:none;" onclick="launchExamNow()">Start Now</button>
                </div>
            </div>
        `;
        testSection.appendChild(instrPanel);
        instrPanel.scrollIntoView({ behavior: "smooth", block: "start" });
        return;
    }
    // ── END CHANGED ──

    resetTestState();

    const studentId = sessionStorage.getItem("studentId");

    panel.style.display = "block";
    list.innerHTML = `<div class="message">Loading questions...</div>`;
    title.innerText = "Test Questions";
    count.innerText = "";

    if (instructions) {
        instructions.innerHTML = "";
    }

    if (reviewSummary) {
        reviewSummary.innerHTML = "";
    }

    if (timer) {
        timer.style.display = "none";
        timer.classList.remove("warning");
        timer.innerText = formatTime(DEFAULT_TEST_DURATION_SECONDS);
    }

    if (submitButton) {
        submitButton.style.display = "none";
        submitButton.disabled = false;
        submitButton.innerText = "Submit";
    }

    if (!studentId) {
        list.innerHTML = `<div class="message">Please log in again to load your test questions.</div>`;
        return;
    }

    try {
        const questionUrl = `../backend/api/get-test-questions.php?student_id=${encodeURIComponent(studentId)}`;
        const response = await fetch(questionUrl);
        const rawText = await response.text();

        let data;
        try {
            const cleanText = rawText
                .replace(/^\uFEFF/, "")
                .replace(/^\s+/, "")
                .trim();

            data = JSON.parse(cleanText);
        } catch (error) {
            console.log("RAW RESPONSE START:", rawText.charCodeAt(0), rawText);
            list.innerHTML = `<div class="message">Invalid response. Check console RAW RESPONSE START.</div>`;
            return;
        }
        if (!data.status) {
            if (data.code === "test_attempt_locked" || data.code === "monthly_tests_complete") {
                updateTestAttemptLock(true, data.message || "");
            }
            list.innerHTML = `<div class="message">${data.message || "Questions could not be loaded."}</div>`;
            return;
        }

        loadedQuestions = data.questions || [];
        loadedCourse = data.course || "Course";
        loadedWeekNumber = Number(data.week_number || 1);
        testDurationSeconds = Number(data.duration_seconds || DEFAULT_TEST_DURATION_SECONDS);
        remainingSeconds = testDurationSeconds;

        title.innerText = `Week ${loadedWeekNumber} - ${loadedCourse} Test`;
        count.innerText = `${loadedQuestions.length} Questions`;

        if (loadedQuestions.length === 0) {
            list.innerHTML = `<div class="message">No questions are available for this course yet.</div>`;
            return;
        }

        list.innerHTML = "";
        if (isExamPage() && sessionStorage.getItem(EXAM_READY_KEY) === "1") {
            beginQuiz();
        } else {
            renderInstructions();
        }
    } catch (error) {
        console.error("Question Error:", error);
        list.innerHTML = `<div class="message">Questions request failed: ${error.message}</div>`;
    }
}

function beginQuiz() {
    const agree = document.getElementById("instructionAgree");
    const list = document.getElementById("questionList");
    const instructions = document.getElementById("testInstructions");
    const timer = document.getElementById("testTimer");
    const submitButton = document.getElementById("submitTestBtn");

    if (agree && !agree.checked) {
        alert("Please accept the instructions before starting the test.");
        return;
    }

    if (!document.body?.classList.contains("exam-body")) {
        sessionStorage.setItem(EXAM_READY_KEY, "1");
        ensureExamDeadline();
        window.location.href = "exam.html";
        return;
    }

    sessionStorage.setItem(EXAM_READY_KEY, "1");
    ensureExamDeadline();
    remainingSeconds = getDeadlineRemainingSeconds();
    autoSubmitStarted = false;
    testStarted = true;
    currentQuestionIndex = 0;
    document.getElementById("testPanel")?.classList.remove("instructions-mode");
    document.body?.classList.add("question-mode");
    if (instructions) {
        instructions.innerHTML = "";
    }

    renderCurrentQuestion();

    if (submitButton) {
        submitButton.style.display = "none";
    }

    if (timer) {
        timer.style.display = "inline-flex";
    }

    startTimer();
}

async function submitTest(autoSubmit = false, previewConfirmed = false) {
    const submitButton = document.getElementById("submitTestBtn");
    const studentId = sessionStorage.getItem("studentId");
    const answers = collectAnswers();
    let submitted = false;

    if (!studentId) {
        alert("Please login again before submitting the test.");
        return;
    }

    if (!testStarted) {
        alert("Please start the test first.");
        return;
    }

    if (!autoSubmit && !previewConfirmed) {
        showSubmitPreview();
        return;
    }

    if (!autoSubmit && previewConfirmed && Object.keys(answers).length === 0) {
        alert("Please answer at least one question before final submit.");
        return;
    }

    stopTimer();

    if (submitButton) {
        submitButton.disabled = true;
        submitButton.innerText = autoSubmit ? "Time up - submitting..." : "Submitting...";
    }

    try {
        const submitUrl = "../backend/api/submit-test.php";
        const response = await fetch(submitUrl, {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                student_id: studentId,
                answers,
                auto_submit: autoSubmit ? 1 : 0
            })
        });

        const rawText = await response.text();

        if (!response.ok) {
            console.error("Submit server response:", rawText);
            alert(`Server error (${response.status}). Console check karein.`);
            if (!autoSubmit) {
                startTimer();
            }
            return;
        }

        let data;
        try {
            data = JSON.parse(rawText.replace(/\uFEFF/g, "").trim());
        } catch (error) {
            console.error("Submit PHP Error:", rawText);
            alert("Server ne invalid response diya. Console check karein.");
            if (!autoSubmit) {
                startTimer();
            }
            return;
        }

        if (!data.status) {
            alert(data.message || "Test submit failed.");
            if (!autoSubmit) {
                startTimer();
            }
            return;
        }
        submitted = true;
        sessionStorage.removeItem(EXAM_READY_KEY);
        sessionStorage.removeItem(EXAM_DEADLINE_KEY);
        testDeadlineMs = null;
        alert(autoSubmit ? "Time is up. Test submitted successfully." : "Test submitted successfully");

        window.location.replace(STUDENT_DASHBOARD_URL);
    } catch (error) {
        console.error("Submit Error:", error);
        alert("Submit request failed: " + error.message);
        if (!autoSubmit) {
            startTimer();
        }
    } finally {
        if (submitButton && !submitted) {
            submitButton.disabled = false;
            submitButton.innerText = "Submit";
        }
    }
}

function renderInstructions() {
    const instructions = document.getElementById("testInstructions");
    const list = document.getElementById("questionList");
    const panel = document.getElementById("testPanel");
    const sidebar = document.getElementById("examSidebar");

    if (!instructions) {
        if (list) {
            list.innerHTML = renderQuestionGroups(loadedQuestions);
        }
        return;
    }

    if (isExamPage()) {
        panel?.classList.add("instructions-mode");
        if (sidebar) {
            sidebar.innerHTML = "";
        }
    }

    if (list) {
        list.innerHTML = "";
    }

    instructions.innerHTML = `
        <div class="instruction-panel">
            <h4>Test Instructions</h4>
            <ul>
                <li>Total questions: ${loadedQuestions.length}</li>
                <li>Time limit: ${Math.round(testDurationSeconds / 60)} minutes. Timer starts after you click Start Now.</li>
                <li>Before final submission, you can preview all answers and use Back to Test to make changes.</li>
                <li>Do not refresh or close the page during the test.</li>
                <li>When time is over, the test will be submitted automatically.</li>
            </ul>
            <div class="instruction-actions">
                <label>
                    <input type="checkbox" id="instructionAgree" onchange="toggleInstructionStart()">
                    I have read the instructions
                </label>
                <button class="start-now-btn" id="startNowBtn" onclick="beginQuiz()" disabled style="display: none;">Start Now</button>
            </div>
        </div>
    `;
}

function toggleInstructionStart() {
    const agree = document.getElementById("instructionAgree");
    const startNow = document.getElementById("startNowBtn");

    if (startNow) {
        const canStart = Boolean(agree?.checked);
        startNow.disabled = !canStart;
        startNow.style.display = canStart ? "inline-flex" : "none";
    }
}

function collectAnswers() {
    recordCurrentAnswer();
    if (isExamPage()) {
        return { ...savedAnswers };
    }

    const answers = {};

    document.querySelectorAll("[data-question-id]").forEach(input => {
        const questionId = input.dataset.questionId;

        if (input.type === "radio") {
            if (input.checked) {
                answers[questionId] = input.value;
            }
            return;
        }

        const value = input.value.trim();
        if (value !== "") {
            answers[questionId] = value;
        }
    });

    return answers;
}

function recordCurrentAnswer(questionIdOverride = "") {
    const currentQuestion = questionIdOverride
        ? loadedQuestions.find(question => String(question.id) === String(questionIdOverride))
        : loadedQuestions[currentQuestionIndex];

    if (!currentQuestion) {
        return;
    }

    const questionId = String(currentQuestion.id);
    const questionIndex = loadedQuestions.findIndex(question => String(question.id) === questionId);
    if (questionIndex !== -1) {
        currentQuestionIndex = questionIndex;
    }

    const inputs = document.querySelectorAll(`[data-question-id="${questionId}"]`);
    let value = "";

    inputs.forEach(input => {
        if (input.type === "radio") {
            if (input.checked) {
                value = input.value;
            }
            return;
        }

        value = input.value.trim();
    });

    if (value) {
        savedAnswers[questionId] = value;
    } else {
        delete savedAnswers[questionId];
    }
}

function showSubmitPreview() {
    const modal = document.getElementById("submitPreviewModal");
    const body = document.getElementById("submitPreviewBody");

    if (!modal || !body) {
        submitTest(false, true);
        return;
    }

    const answers = collectAnswers();
    const answeredCount = Object.keys(answers).length;

    body.innerHTML = `
        <div class="message">
            Answered: ${answeredCount}/${loadedQuestions.length} | Time left: ${formatTime(Math.max(remainingSeconds, 0))}
        </div>
        ${loadedQuestions.map((question, index) => {
        const id = String(question.id);
        const answer = answers[id] || "";

        return `
                <div class="preview-item">
                    <h4>Q${index + 1}: ${escapeHtml(question.question)}</h4>
                    ${renderPreviewAnswer(question, answer)}
                </div>
            `;
    }).join("")}
    `;

    modal.style.display = "flex";
}

function renderPreviewAnswer(question, answer) {
    if (!answer) {
        return `<div class="preview-answer empty">Not answered</div>`;
    }

    if (question.question_type === "mcq") {
        const options = [question.option1, question.option2, question.option3, question.option4]
            .filter(option => option && String(option).trim() !== "");

        return `
            <div class="preview-choice-list">
                <div class="preview-answer-label">Selected option</div>
                ${options.map(option => {
            const selected = String(option) === String(answer);
            return `
                        <div class="preview-choice ${selected ? "selected" : ""}">
                            <span>${escapeHtml(option)}</span>
                            ${selected ? "<strong>Clicked</strong>" : ""}
                        </div>
                    `;
        }).join("")}
            </div>
        `;
    }

    return `
        <div class="preview-answer-label">Written answer</div>
        <div class="preview-answer">${escapeHtml(answer)}</div>
    `;
}

function closeSubmitPreview() {
    const modal = document.getElementById("submitPreviewModal");

    if (modal) {
        modal.style.display = "none";
    }
}

function editPreviewQuestion(questionId) {
    closeSubmitPreview();
    scrollToQuestion(questionId);
}

function confirmPreviewSubmit() {
    closeSubmitPreview();
    submitTest(false, true);
}

function renderQuestionGroups(questions) {
    if (isExamPage()) {
        return "";
    }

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
        .map(type => `
            <div class="question-category">
                <h4>${labels[type] || escapeHtml(type)}</h4>
                ${groups[type].map(question => renderQuestion(question, questionIndex++)).join("")}
            </div>
        `)
        .join("");
}

function renderQuestion(question, index) {
    if (isExamPage()) {
        const type = String(question.question_type || "").replace("_", " ");
        const marks = Number(question.marks || 0);

        return `
            <div class="exam-question-shell" id="questionCard_${question.id}">
                <div class="exam-header-row">
                    <div class="exam-question-meta">
                        <span class="exam-counter">Question ${index + 1} of ${loadedQuestions.length}</span>
                        <span class="exam-type">${escapeHtml(type)}</span>
                        <span class="exam-marks">${marks} Mark${marks === 1 ? "" : "s"}</span>
                    </div>
                </div>
                <h2 class="exam-question-title">${escapeHtml(question.question)}</h2>
                <div class="exam-answer-area">${renderAnswerField(question)}</div>
            </div>
        `;
    }

    const type = String(question.question_type || "").replace("_", " ");
    const marks = Number(question.marks || 0);

    return `
        <div class="question-card" id="questionCard_${question.id}">
            <div class="question-meta">
                <span>Question ${index + 1} - ${escapeHtml(type)}</span>
                <span>${marks} Mark${marks === 1 ? "" : "s"}</span>
            </div>
            <p class="question-title">${escapeHtml(question.question)}</p>
            ${renderAnswerField(question)}
        </div>
    `;
}

function renderAnswerField(question) {
    const questionId = String(question.id);
    const savedAnswer = savedAnswers[questionId] || "";

    if (question.question_type === "mcq") {
        const options = [question.option1, question.option2, question.option3, question.option4]
            .filter(option => option && String(option).trim() !== "");

        if (isExamPage()) {
            return `
                ${options.map((option, index) => {
                const optionText = String(option);
                const selected = optionText === String(savedAnswer);
                return `
                        <label class="exam-option ${selected ? "selected" : ""}">
                            <input type="radio" name="question_${question.id}" data-question-id="${question.id}" value="${escapeHtml(optionText)}" tabindex="-1" ${selected ? "checked" : ""}>
                            <span class="exam-option-key">${String.fromCharCode(65 + index)}</span>
                            <span>${escapeHtml(optionText)}</span>
                        </label>
                    `;
            }).join("")}
            `;
        }

        return `
            <div class="options">
                ${options.map(option => `
                    <label class="option">
                        <input type="radio" name="question_${question.id}" data-question-id="${question.id}" value="${escapeHtml(option)}" tabindex="-1">
                        <span>${escapeHtml(option)}</span>
                    </label>
                `).join("")}
            </div>
        `;
    }

    if (question.question_type === "fill_blanks") {
        if (isExamPage()) {
            return `<input class="exam-input" type="text" data-question-id="${question.id}" value="${escapeHtml(savedAnswer)}" placeholder="Type your answer">`;
        }
        return `<input class="answer-input" type="text" data-question-id="${question.id}" placeholder="Type your answer">`;
    }

    if (question.question_type === "coding") {
        if (isExamPage()) {
            return `<textarea class="exam-textarea" data-question-id="${question.id}" placeholder="Write your code">${escapeHtml(savedAnswer)}</textarea>`;
        }
        return `<textarea class="answer-input" rows="8" data-question-id="${question.id}" placeholder="Write your code"></textarea>`;
    }

    if (isExamPage()) {
        return `<textarea class="exam-textarea" data-question-id="${question.id}" placeholder="Write your answer">${escapeHtml(savedAnswer)}</textarea>`;
    }

    return `<textarea class="answer-input" rows="5" data-question-id="${question.id}" placeholder="Write your answer"></textarea>`;
}

function bindAnswerTracking() {
    document.querySelectorAll("[data-question-id]").forEach(input => {
        input.addEventListener("input", () => {
            recordCurrentAnswer(input.dataset.questionId);
            renderReviewSummary();
        });
        input.addEventListener("change", () => {
            recordCurrentAnswer(input.dataset.questionId);
            updateSelectedOptionState(input);
            renderReviewSummary();
            if (isExamPage()) {
                renderExamSidebar();
            }
        });
    });
}

function updateSelectedOptionState(input) {
    if (!input || input.type !== "radio") {
        return;
    }

    document.querySelectorAll("input[type='radio']").forEach(radio => {
        if (radio.name !== input.name) {
            return;
        }

        radio.closest(".exam-option, .option")?.classList.toggle("selected", radio.checked);
    });
}

function renderReviewSummary() {
    if (isExamPage()) {
        renderExamSidebar();
        return;
    }

    const reviewSummary = document.getElementById("reviewSummary");

    if (!reviewSummary || !testStarted) {
        return;
    }

    const answers = collectAnswers();

    reviewSummary.innerHTML = `
        <div class="review-summary">
            <h4>Question Review</h4>
            <div class="jump-control">
                <label for="jumpQuestionSelect">Jump to question</label>
                <select id="jumpQuestionSelect">
                    ${loadedQuestions.map((question, index) => {
        const id = String(question.id);
        const answeredLabel = answers[id] ? " - Answered" : " - Not answered";
        const reviewLabel = reviewQuestionIds.has(id) ? " - Review" : "";
        return `<option value="${id}">Question ${index + 1}${answeredLabel}${reviewLabel}</option>`;
    }).join("")}
                </select>
                <button class="jump-btn" type="button" onclick="jumpToSelectedQuestion()">Go</button>
            </div>
            <div class="review-grid">
                ${loadedQuestions.map((question, index) => {
        const id = String(question.id);
        const statusClass = reviewQuestionIds.has(id) ? "review" : answers[id] ? "answered" : "";
        return `<button class="status-pill ${statusClass}" type="button" onclick="scrollToQuestion('${id}')">Q${index + 1}</button>`;
    }).join("")}
            </div>
        </div>
    `;
}

function renderCurrentQuestion() {
    const list = document.getElementById("inlineQuestionPane") || document.getElementById("questionList");

    if (!list || loadedQuestions.length === 0) {
        return;
    }

    currentQuestionIndex = Math.max(0, Math.min(currentQuestionIndex, loadedQuestions.length - 1));
    list.innerHTML = isExamPage()
        ? loadedQuestions.map((question, index) => renderQuestion(question, index)).join("")
        : renderQuestion(loadedQuestions[currentQuestionIndex], currentQuestionIndex);
    bindAnswerTracking();
    renderExamSidebar();
}

function renderExamSidebar() {
    const sidebar = document.getElementById("examSidebar");

    if (!sidebar || !testStarted) {
        return;
    }

    const answeredCount = Object.keys(savedAnswers).length;
    const currentQuestion = loadedQuestions[currentQuestionIndex];
    const currentId = currentQuestion ? String(currentQuestion.id) : "";
    sidebar.innerHTML = `
        <div class="exam-palette-card">
            <div class="palette-heading">
                <h2>Question palette</h2>
                <span>${answeredCount}/${loadedQuestions.length}</span>
            </div>
            <div class="palette-grid">
                ${loadedQuestions.map((question, index) => {
        const id = String(question.id);
        const classes = [
            id === currentId ? "current" : "",
            savedAnswers[id] ? "answered" : "",
            reviewQuestionIds.has(id) ? "flagged" : ""
        ].filter(Boolean).join(" ");
        return `<button class="palette-cell ${classes}" type="button" onclick="scrollToQuestion('${id}')">${index + 1}</button>`;
    }).join("")}
            </div>
            <div class="exam-side-actions">
                <button class="exam-side-btn" type="button" onclick="goToNextQuestion()">${currentQuestionIndex + 1 === loadedQuestions.length ? "Last Question" : "Next"}</button>
                <button class="exam-submit-btn" type="button" onclick="submitTest()">Submit</button>
            </div>
        </div>
    `;
}

function jumpToSelectedQuestion() {
    const select = document.getElementById(isExamPage() ? "examJumpSelect" : "jumpQuestionSelect");

    if (!select || !select.value) {
        return;
    }

    scrollToQuestion(select.value);
}

function toggleMobileJumpMenu() {
    document.getElementById("mobileJumpMenu")?.classList.toggle("open");
}

function jumpToMobileQuestion(questionId) {
    document.getElementById("mobileJumpMenu")?.classList.remove("open");
    scrollToQuestion(questionId);
}

function saveAndNext(questionId) {
    if (isExamPage()) {
        recordCurrentAnswer();
        if (currentQuestionIndex < loadedQuestions.length - 1) {
            currentQuestionIndex += 1;
            renderExamSidebar();
            const nextQuestion = loadedQuestions[currentQuestionIndex];
            scrollQuestionIntoView(nextQuestion.id);
            focusQuestionInput(nextQuestion.id);
            scrollExamSection("question");
            return;
        }

        renderExamSidebar();
        scrollExamSection("palette");
        return;
    }

    renderReviewSummary();

    const currentIndex = loadedQuestions.findIndex(question => String(question.id) === String(questionId));

    if (currentIndex === -1) {
        return;
    }

    const nextQuestion = loadedQuestions[currentIndex + 1];

    if (nextQuestion) {
        scrollToQuestion(nextQuestion.id);
        focusQuestionInput(nextQuestion.id);
        return;
    }

    const submitButton = document.getElementById("submitTestBtn");
    if (submitButton) {
        submitButton.scrollIntoView({ behavior: "smooth", block: "center" });
    }
}

function saveQuestion(questionId) {
    if (questionId) {
        recordCurrentAnswer(questionId);
    } else {
        recordCurrentAnswer();
    }

    renderReviewSummary();

    if (isExamPage()) {
        renderExamSidebar();
        return;
    }
}

function goToNextQuestion() {
    if (!isExamPage() || loadedQuestions.length === 0) {
        return;
    }

    recordCurrentAnswer();

    if (currentQuestionIndex >= loadedQuestions.length - 1) {
        renderExamSidebar();
        scrollExamSection("palette");
        return;
    }

    currentQuestionIndex += 1;
    renderExamSidebar();
    const nextQuestion = loadedQuestions[currentQuestionIndex];
    scrollQuestionIntoView(nextQuestion.id);
    focusQuestionInput(nextQuestion.id);
    scrollExamSection("question");
}

function focusQuestionInput(questionId) {
    setTimeout(() => {
        const nextInput = document.querySelector(`[data-question-id="${questionId}"]`);

        if (nextInput) {
            nextInput.focus({ preventScroll: true });
        }
    }, 350);
}

function toggleReview(questionId) {
    recordCurrentAnswer();
    const id = String(questionId);

    if (reviewQuestionIds.has(id)) {
        reviewQuestionIds.delete(id);
    } else {
        reviewQuestionIds.add(id);
    }

    const button = document.querySelector(`#questionCard_${id} .review-btn`);
    if (button) {
        button.innerText = reviewQuestionIds.has(id) ? "Remove Review Mark" : "Mark for Review";
    }

    if (isExamPage()) {
        renderExamSidebar();
        return;
    }

    renderReviewSummary();
}

function scrollToQuestion(questionId) {
    if (isExamPage()) {
        recordCurrentAnswer();
        const targetIndex = loadedQuestions.findIndex(question => String(question.id) === String(questionId));

        if (targetIndex !== -1) {
            currentQuestionIndex = targetIndex;
            renderExamSidebar();
            scrollQuestionIntoView(questionId);
            focusQuestionInput(questionId);
            scrollExamSection("question");
        }

        return;
    }

    const card = document.getElementById(`questionCard_${questionId}`);
    if (card) {
        card.scrollIntoView({ behavior: "smooth", block: "start" });
    }
}

function startTimer() {
    stopTimer();
    ensureExamDeadline();
    remainingSeconds = getDeadlineRemainingSeconds();
    updateTimerUI();

    if (remainingSeconds <= 0) {
        triggerAutoSubmit();
        return;
    }

    timerInterval = setInterval(() => {
        remainingSeconds = getDeadlineRemainingSeconds();
        updateTimerUI();

        if (remainingSeconds <= 0) {
            triggerAutoSubmit();
        }
    }, 1000);
}

function createExamDeadline(durationSeconds = testDurationSeconds) {
    const safeDuration = Math.max(1, Number(durationSeconds) || DEFAULT_TEST_DURATION_SECONDS);
    testDeadlineMs = Date.now() + (safeDuration * 1000);
    sessionStorage.setItem(EXAM_DEADLINE_KEY, String(testDeadlineMs));
    return testDeadlineMs;
}

function ensureExamDeadline() {
    const storedDeadline = Number(sessionStorage.getItem(EXAM_DEADLINE_KEY));

    if (Number.isFinite(storedDeadline) && storedDeadline > 0) {
        testDeadlineMs = storedDeadline;
        return testDeadlineMs;
    }

    return createExamDeadline(testDurationSeconds);
}

function getDeadlineRemainingSeconds() {
    const deadline = ensureExamDeadline();
    return Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
}

function triggerAutoSubmit() {
    if (autoSubmitStarted) {
        return;
    }

    autoSubmitStarted = true;
    remainingSeconds = 0;
    stopTimer();
    updateTimerUI();
    submitTest(true);
}

function stopTimer() {
    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }
}

function updateTimerUI() {
    const timer = document.getElementById("testTimer");

    if (!timer) {
        return;
    }

    const safeRemainingSeconds = Math.max(remainingSeconds, 0);
    timer.innerText = formatTime(safeRemainingSeconds);
    timer.setAttribute("aria-label", `Time remaining: ${formatTime(safeRemainingSeconds)}`);
    timer.classList.toggle("warning", remainingSeconds <= 300);
}

function formatTime(totalSeconds) {
    const minutes = Math.floor(totalSeconds / 60);
    const seconds = totalSeconds % 60;
    return `${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
}

function resetTestState() {
    stopTimer();
    loadedQuestions = [];
    loadedCourse = "";
    testDurationSeconds = DEFAULT_TEST_DURATION_SECONDS;
    remainingSeconds = DEFAULT_TEST_DURATION_SECONDS;
    testDeadlineMs = null;
    autoSubmitStarted = false;
    testStarted = false;
    document.body?.classList.remove("question-mode");
    currentQuestionIndex = 0;
    Object.keys(savedAnswers).forEach(questionId => delete savedAnswers[questionId]);
    reviewQuestionIds.clear();
    closeSubmitPreview();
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

function getSafeActionUrl(value) {
    const url = String(value || "").trim();

    if (!url) {
        return "";
    }

    if (
        url.startsWith("#") ||
        url.startsWith("/") ||
        url.startsWith("http://") ||
        url.startsWith("https://") ||
        (!url.includes(":") && !url.startsWith("//"))
    ) {
        return url;
    }

    return "";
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

// ── ADDED: dashboard instruction panel helpers ──
function toggleDashboardStart() {
    const checkbox = document.getElementById("dashboardInstructionAgree");
    const btn = document.getElementById("dashboardStartNowBtn");
    if (!btn || !checkbox) return;
    btn.disabled = !checkbox.checked;
    btn.style.display = checkbox.checked ? "inline-flex" : "none";
}

function launchExamNow() {
    sessionStorage.setItem(EXAM_READY_KEY, "1");
    ensureExamDeadline();
    window.location.href = "exam.html";
}
// ── END ADDED ──

window.getStudentData = getStudentData;
window.getStudentNotifications = getStudentNotifications;
window.toggleNotificationPanel = toggleNotificationPanel;
window.focusNotificationIcon = focusNotificationIcon;
window.markNotificationRead = markNotificationRead;
window.submitExtensionRequest = submitExtensionRequest;
window.startTest = startTest;
window.beginQuiz = beginQuiz;
window.toggleInstructionStart = toggleInstructionStart;
window.toggleDashboardStart = toggleDashboardStart;
window.launchExamNow = launchExamNow;
window.toggleReview = toggleReview;
window.saveQuestion = saveQuestion;
window.saveAndNext = saveAndNext;
window.goToNextQuestion = goToNextQuestion;
window.scrollToQuestion = scrollToQuestion;
window.jumpToSelectedQuestion = jumpToSelectedQuestion;
window.toggleMobileJumpMenu = toggleMobileJumpMenu;
window.jumpToMobileQuestion = jumpToMobileQuestion;
window.closeSubmitPreview = closeSubmitPreview;
window.editPreviewQuestion = editPreviewQuestion;
window.confirmPreviewSubmit = confirmPreviewSubmit;
window.submitTest = submitTest;
window.downloadStudentBadge = downloadStudentBadge;
window.shareStudentBadgeOnLinkedIn = shareStudentBadgeOnLinkedIn;
window.copyStudentBadgeCaption = copyStudentBadgeCaption;
window.logout = logout;

getStudentData();