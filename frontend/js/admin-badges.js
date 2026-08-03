// Admin Badges page logic

if (!isValidAdminSession()) {
    sessionStorage.clear();
    window.location.replace("adminlogin.html");
}

let allAdminBadgeStudents = [];

function isValidAdminSession() {
    const token = sessionStorage.getItem("authToken");
    const role = sessionStorage.getItem("authRole");

    if (!token || role !== "admin") {
        return false;
    }

    try {
        const payload = JSON.parse(atob(token.split(".")[1].replace(/-/g, "+").replace(/_/g, "/")));
        return !payload.exp || payload.exp * 1000 > Date.now();
    } catch (error) {
        return false;
    }
}

async function loadAdminBadges() {
    const tbody = document.getElementById("adminBadgeTableBody");

    try {
        const response = await fetch("../backend/api/get-all-badges.php", {
            cache: "no-store"
        });
        const rawText = await response.text();

        let data;
        try {
            data = JSON.parse(rawText);
        } catch (error) {
            console.error("Admin Badges PHP Error:", rawText);
            tbody.innerHTML = `<tr><td colspan="6" class="ab-empty">Server returned an invalid response.</td></tr>`;
            return;
        }

        if (!data.status) {
            tbody.innerHTML = `<tr><td colspan="6" class="ab-empty">${escapeHtml(data.message || "Could not load badges.")}</td></tr>`;
            return;
        }

        const students = Array.isArray(data.students) ? data.students : [];
        allAdminBadgeStudents = students.filter(student => Number(student.badge_count || 0) > 0);
        renderAdminBadgeTable(allAdminBadgeStudents);
    } catch (error) {
        console.error("Admin Badges Error:", error);
        tbody.innerHTML = `<tr><td colspan="6" class="ab-empty">Request failed: ${escapeHtml(error.message)}</td></tr>`;
    }
}

function renderAdminBadgeTable(students) {
    const tbody = document.getElementById("adminBadgeTableBody");

    if (!tbody) {
        return;
    }

    if (students.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" class="ab-empty">No students have earned a badge yet.</td></tr>`;
        return;
    }

    tbody.innerHTML = students.map(student => {
        const currentLevel = Number(student.current_level || 0);
        const hasBadges = (student.badges || []).length > 0;
        const badgeCourses = (student.badges || []).map(badge => badge.course || "").join(" ");

        return `
            <tr data-search="${escapeHtml(`${student.name || ""} ${student.email || ""} ${student.course || ""} ${badgeCourses}`.toLowerCase())}">
                <td>${escapeHtml(student.name || "-")}</td>
                <td>${escapeHtml(student.email || "-")}</td>
                <td>${escapeHtml(student.course || "-")}</td>
                <td>
                    ${currentLevel > 0
                ? `<span class="ab-level-pill">Level ${currentLevel}</span>`
                : `<span class="ab-level-pill none">No Level Yet</span>`}
                </td>
                <td>${renderAdminCourseLevelSummary(student.badges || [])}</td>
                <td>
                    <button class="ab-view-btn" type="button" ${hasBadges ? "" : "disabled"} onclick="openAdminBadgeModal(${Number(student.id)})">
                        ${hasBadges ? "View Badges" : "No Badges"}
                    </button>
                </td>
            </tr>
        `;
    }).join("");
}

function filterAdminBadgeTable() {
    const query = (document.getElementById("adminBadgeSearch")?.value || "").trim().toLowerCase();

    if (!query) {
        renderAdminBadgeTable(allAdminBadgeStudents);
        return;
    }

    const filtered = allAdminBadgeStudents.filter(student => {
        const badgeCourses = (student.badges || []).map(badge => badge.course || "").join(" ");
        const haystack = `${student.name || ""} ${student.email || ""} ${student.course || ""} ${badgeCourses}`.toLowerCase();
        return haystack.includes(query);
    });

    renderAdminBadgeTable(filtered);
}

function openAdminBadgeModal(studentId) {
    const student = allAdminBadgeStudents.find(item => Number(item.id) === Number(studentId));
    const modal = document.getElementById("adminBadgeModal");
    const grid = document.getElementById("adminBadgeModalGrid");
    const title = document.getElementById("adminBadgeModalTitle");

    if (!student || !modal || !grid || !title) {
        return;
    }

    title.innerText = `${student.name || "Student"} - Verified Badges`;

    const badges = Array.isArray(student.badges) ? student.badges.slice() : [];
    const courseGroups = getAdminBadgeCourseGroups(badges, student.course || "Course");

    if (badges.length === 0) {
        grid.innerHTML = `<div class="ab-empty">No badges earned yet.</div>`;
    } else {
        grid.innerHTML = courseGroups.map(group => `
            <section class="ab-course-badge-group" aria-label="${escapeHtml(group.course)} badges">
                <div class="ab-course-badge-head">
                    <h3>${escapeHtml(group.course)}</h3>
                    <span>${group.badges.length}/4 Levels completed</span>
                </div>
                <div class="ab-course-badge-grid">
                    ${group.badges.map(renderAdminBadgeCard).join("")}
                </div>
            </section>
        `).join("");
    }

    modal.classList.add("open");
}

function renderAdminCourseLevelSummary(badges) {
    const groups = getAdminBadgeCourseGroups(badges, "Course");

    return `
        <div class="ab-course-level-summary">
            ${groups.map(group => {
                const earnedLevels = new Set(group.badges.map(getAdminBadgeLevel));
                const dots = [1, 2, 3, 4].map(level => `
                    <span class="ab-badge-dot ${earnedLevels.has(level) ? "earned" : ""}"
                        title="${escapeHtml(group.course)} Level ${level} ${earnedLevels.has(level) ? "Completed" : "Locked"}">${level}</span>
                `).join("");

                return `
                    <div class="ab-course-level-row">
                        <span title="${escapeHtml(group.course)}">${escapeHtml(group.course)}</span>
                        <div class="ab-badge-dots">${dots}</div>
                    </div>
                `;
            }).join("")}
        </div>
    `;
}

function getAdminBadgeCourseGroups(badges, fallbackCourse) {
    const groups = new Map();

    (Array.isArray(badges) ? badges : []).forEach(badge => {
        const course = String(badge.course || fallbackCourse || "Course");
        const key = course.trim().toLowerCase();

        if (!groups.has(key)) {
            groups.set(key, { course, badges: [] });
        }

        groups.get(key).badges.push(badge);
    });

    return Array.from(groups.values()).map(group => ({
        ...group,
        badges: group.badges.sort((a, b) => getAdminBadgeLevel(a) - getAdminBadgeLevel(b))
    }));
}

function getAdminBadgeLevel(badge) {
    return Math.max(1, Math.min(4, Number(badge?.level || badge?.week_number || 1)));
}

function renderAdminBadgeCard(badge) {
    const level = getAdminBadgeLevel(badge);
    const score = normalizeAdminPercentage(badge.score_percentage ?? 0);
    const issuedOn = formatAdminBadgeDate(badge.issued_on);
    const course = String(badge.course || "Course");
    const longCourseClass = course.length > 20 ? " is-long" : "";
    const stars = "\u2605".repeat(level);

    return `
        <article class="ab-badge-card">
            <div class="selected-level-badge"
                role="img"
                aria-label="${escapeHtml(`${course}, Level ${level} completed, ${level} star${level === 1 ? "" : "s"}`)}">
                <img src="assets/badges/b${level}.png" alt="" aria-hidden="true">
                <div class="selected-badge-course${longCourseClass}">${escapeHtml(course)}</div>
                <div class="selected-badge-stars" aria-hidden="true">${stars}</div>
                <div class="selected-badge-ribbon-label level">Level ${level}</div>
                <div class="selected-badge-ribbon-label completed">Completed</div>
            </div>
            <div class="ab-badge-details">
                <h4>Level ${level} Completed</h4>
                <p>${escapeHtml(course)} - ${score}% - ${escapeHtml(issuedOn)}</p>
            </div>
        </article>
    `;
}

function closeAdminBadgeModal() {
    document.getElementById("adminBadgeModal")?.classList.remove("open");
}

document.getElementById("adminBadgeModal")?.addEventListener("click", event => {
    if (event.target.id === "adminBadgeModal") {
        closeAdminBadgeModal();
    }
});

function normalizeAdminPercentage(value) {
    return Math.max(0, Math.min(100, Number(value) || 0));
}

function formatAdminBadgeDate(value) {
    if (!value) {
        return "Date unavailable";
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

function logout(redirectTo = "index.html") {
    sessionStorage.clear();
    window.location.href = redirectTo;
}

window.filterAdminBadgeTable = filterAdminBadgeTable;
window.openAdminBadgeModal = openAdminBadgeModal;
window.closeAdminBadgeModal = closeAdminBadgeModal;
window.logout = logout;

loadAdminBadges();
