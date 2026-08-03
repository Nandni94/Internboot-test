// Fetch Admin Dashboard Data

async function getDashboardData() {

    try {

        const response = await fetch(
            "../backend/api/get-admin-data.php"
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

            // Dashboard Stats
            document.getElementById("totalStudents").innerText =
                data.totalStudents;

            document.getElementById("totalTests").innerText =
                data.totalTests;

            document.getElementById("completedTests").innerText =
                data.completedTests;

            document.getElementById("pendingTests").innerText =
                data.pendingTests;

            // Student Table
            let tableBody = document.getElementById("studentTableBody");

            // ✅ tableBody null check
            if (tableBody) {
                tableBody.innerHTML = "";

                data.students.forEach(student => {
                    tableBody.innerHTML += `
                        <tr>
                            <td>${student.id}</td>
                            <td>${student.name}</td>
                            <td>${student.email}</td>
                            <td>${student.course}</td>
                        </tr>
                    `;
                });
            }

        } else {
            alert(data.message);
        }

    } catch (error) {
        console.log("Error:", error);
    }
}

// Run Function
getDashboardData();

// ✅ Logout - session clear karke redirect
function logout() {
    sessionStorage.clear();
    window.location.href = "index.html";
}
