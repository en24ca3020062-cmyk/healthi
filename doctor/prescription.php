<?php

$doctorName = "Dr. Aarav Sharma";

$prescriptions = [
    [
        "id" => "PRE-1001",
        "patient" => "Rahul Verma",
        "patient_id" => "PAT-1001",
        "date" => "2026-11-23",
        "diagnosis" => "Seasonal Allergy",
        "medicines" => 2
    ],
    [
        "id" => "PRE-1002",
        "patient" => "Priya Sharma",
        "patient_id" => "PAT-1002",
        "date" => "2026-11-22",
        "diagnosis" => "General Checkup",
        "medicines" => 1
    ],
    [
        "id" => "PRE-1003",
        "patient" => "Amit Patel",
        "patient_id" => "PAT-1003",
        "date" => "2026-11-21",
        "diagnosis" => "Follow-up Consultation",
        "medicines" => 3
    ]
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Prescriptions | Health.i</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        .prescription-container {
            max-width: 1200px;
            margin: auto;
            padding: 30px 20px;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            color: #183b56;
            margin-bottom: 8px;
        }

        .page-heading p {
            color: #64748b;
        }

        .prescription-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border: 1px solid #e5eaf0;
            border-radius: 12px;
        }

        .stat-card p {
            color: #64748b;
            font-size: 14px;
        }

        .stat-card h2 {
            color: #183b56;
            margin-top: 8px;
        }

        .prescription-card {
            background: white;
            border: 1px solid #e5eaf0;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 25px;
        }

        .prescription-card h2 {
            color: #183b56;
            margin-bottom: 8px;
            font-size: 20px;
        }

        .description {
            color: #64748b;
            font-size: 14px;
            margin-bottom: 22px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            color: #334155;
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 11px;
            border: 1px solid #dce3eb;
            border-radius: 7px;
            font-size: 14px;
            box-sizing: border-box;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 85px;
        }

        .medicine-box {
            background: #f8fafc;
            border: 1px solid #e5eaf0;
            border-radius: 9px;
            padding: 18px;
            margin-bottom: 15px;
        }

        .medicine-box h3 {
            color: #183b56;
            font-size: 16px;
            margin-bottom: 15px;
        }

        .medicine-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr;
            gap: 12px;
        }

        .btn {
            border: none;
            padding: 11px 18px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
        }

        .add-btn {
            background: #e0f2fe;
            color: #0369a1;
        }

        .remove-btn {
            background: #fee2e2;
            color: #b91c1c;
            margin-top: 12px;
        }

        .submit-btn {
            background: #1593a1;
            color: white;
            padding: 12px 25px;
        }

        .submit-btn:hover {
            background: #117985;
        }

        .history-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        .history-table th,
        .history-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #edf0f4;
            font-size: 14px;
        }

        .history-table th {
            background: #f8fafc;
            color: #475569;
        }

        .history-table td {
            color: #475569;
        }

        .view-btn {
            background: #e0f2fe;
            color: #0369a1;
            padding: 7px 12px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .empty-message {
            text-align: center;
            color: #64748b;
            padding: 20px;
        }

        @media(max-width: 750px) {
            .prescription-stats {
                grid-template-columns: 1fr;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .medicine-grid {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media print {

            body * {
                visibility: hidden;
            }

            #printArea,
            #printArea * {
                visibility: visible;
            }

            #printArea {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
            }

            .no-print {
                display: none !important;
            }

        }

    </style>

</head>

<body>

<?php include("../includes/header.php"); ?>

<div class="prescription-container">

    <div class="page-heading">

        <h1>Prescription Management</h1>

        <p>Create and manage patient prescriptions.</p>

    </div>


    <!-- STATISTICS -->

    <div class="prescription-stats">

        <div class="stat-card">
            <p>Total Prescriptions</p>
            <h2 id="totalPrescriptions">
                <?= count($prescriptions) ?>
            </h2>
        </div>

        <div class="stat-card">
            <p>Today's Prescriptions</p>
            <h2>0</h2>
        </div>

        <div class="stat-card">
            <p>Doctor</p>
            <h2 style="font-size:18px;">
                <?= $doctorName ?>
            </h2>
        </div>

    </div>


    <!-- CREATE PRESCRIPTION -->

    <div class="prescription-card no-print">

        <h2>Create New Prescription</h2>

        <p class="description">
            Enter patient details and prescription information.
        </p>

        <form id="prescriptionForm">

            <div class="form-grid">

                <div class="form-group">

                    <label>Patient Name</label>

                    <input
                        type="text"
                        id="patientName"
                        placeholder="Enter patient name"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Patient ID</label>

                    <input
                        type="text"
                        id="patientId"
                        placeholder="Example: PAT-1001"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Prescription Date</label>

                    <input
                        type="date"
                        id="prescriptionDate"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Diagnosis</label>

                    <input
                        type="text"
                        id="diagnosis"
                        placeholder="Enter diagnosis"
                        required
                    >

                </div>

            </div>


            <!-- MEDICINES -->

            <h2 style="margin-top:20px;">
                Medicine Details
            </h2>

            <p class="description">
                Enter medicine information as determined by the treating doctor.
            </p>

            <div id="medicineContainer">

                <div class="medicine-box">

                    <h3>Medicine 1</h3>

                    <div class="medicine-grid">

                        <div class="form-group">

                            <label>Medicine Name</label>

                            <input
                                type="text"
                                class="medicine-name"
                                placeholder="Medicine name"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Dosage</label>

                            <input
                                type="text"
                                class="medicine-dosage"
                                placeholder="As prescribed"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Frequency</label>

                            <select class="medicine-frequency">

                                <option value="">Select</option>
                                <option>Once daily</option>
                                <option>Twice daily</option>
                                <option>Three times daily</option>
                                <option>As directed</option>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Duration</label>

                            <input
                                type="text"
                                class="medicine-duration"
                                placeholder="e.g. 5 days"
                                required
                            >

                        </div>

                    </div>

                </div>

            </div>


            <button
                type="button"
                class="btn add-btn"
                onclick="addMedicine()"
            >
                + Add Another Medicine
            </button>


            <div class="form-group" style="margin-top:22px;">

                <label>Additional Instructions</label>

                <textarea
                    id="instructions"
                    placeholder="Enter any additional instructions..."
                ></textarea>

            </div>


            <button type="submit" class="btn submit-btn">
                Generate Prescription
            </button>

        </form>

    </div>


    <!-- GENERATED PRESCRIPTION -->

    <div
        class="prescription-card"
        id="printArea"
        style="display:none;"
    >

        <div style="text-align:center;">

            <h1 style="color:#1593a1;">
                Health.i
            </h1>

            <p>Digital Healthcare Management System</p>

            <hr style="margin:20px 0;">

            <h2>MEDICAL PRESCRIPTION</h2>

        </div>

        <div id="generatedDetails"></div>

        <div style="margin-top:35px;">

            <p>
                <strong>Doctor:</strong>
                <?= $doctorName ?>
            </p>

            <p>
                <strong>Specialization:</strong>
                Cardiologist
            </p>

            <br>

            <p>Doctor's Signature: __________________</p>

        </div>

        <button
            class="btn submit-btn no-print"
            onclick="window.print()"
        >
            Print Prescription
        </button>

    </div>


    <!-- PRESCRIPTION HISTORY -->

    <div class="prescription-card no-print">

        <h2>Prescription History</h2>

        <p class="description">
            Previously generated prescription records.
        </p>

        <div class="table-wrapper">

            <table class="history-table">

                <thead>

                    <tr>
                        <th>Prescription ID</th>
                        <th>Patient</th>
                        <th>Date</th>
                        <th>Diagnosis</th>
                        <th>Medicines</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody id="historyBody">

                    <?php foreach ($prescriptions as $prescription): ?>

                        <tr>

                            <td>
                                <?= htmlspecialchars($prescription['id']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($prescription['patient']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($prescription['date']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($prescription['diagnosis']) ?>
                            </td>

                            <td>
                                <?= $prescription['medicines'] ?>
                            </td>

                            <td>
                                <button
                                    class="btn view-btn"
                                    onclick="alert('This is a sample prescription record.')"
                                >
                                    View
                                </button>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>


<?php include("../includes/footer.php"); ?>


<script>

    let medicineCount = 1;

    // Set today's date
    document.getElementById("prescriptionDate").value =
        new Date().toISOString().split("T")[0];


    // Add medicine fields
    function addMedicine() {

        medicineCount++;

        const container =
            document.getElementById("medicineContainer");

        const medicineBox = document.createElement("div");

        medicineBox.className = "medicine-box";

        medicineBox.innerHTML = `

            <h3>Medicine ${medicineCount}</h3>

            <div class="medicine-grid">

                <div class="form-group">
                    <label>Medicine Name</label>
                    <input type="text"
                        class="medicine-name"
                        placeholder="Medicine name"
                        required>
                </div>

                <div class="form-group">
                    <label>Dosage</label>
                    <input type="text"
                        class="medicine-dosage"
                        placeholder="As prescribed"
                        required>
                </div>

                <div class="form-group">
                    <label>Frequency</label>
                    <select class="medicine-frequency" required>
                        <option value="">Select</option>
                        <option>Once daily</option>
                        <option>Twice daily</option>
                        <option>Three times daily</option>
                        <option>As directed</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Duration</label>
                    <input type="text"
                        class="medicine-duration"
                        placeholder="e.g. 5 days"
                        required>
                </div>

            </div>

            <button
                type="button"
                class="btn remove-btn"
                onclick="removeMedicine(this)"
            >
                Remove Medicine
            </button>

        `;

        container.appendChild(medicineBox);

    }


    // Remove medicine fields
    function removeMedicine(button) {

        button.closest(".medicine-box").remove();

        medicineCount = 0;

        document.querySelectorAll(".medicine-box").forEach((box, index) => {

            medicineCount++;

            box.querySelector("h3").textContent =
                "Medicine " + (index + 1);

        });

    }


    // Generate prescription
    document.getElementById("prescriptionForm")
        .addEventListener("submit", function(e) {

        e.preventDefault();

        const patientName =
            document.getElementById("patientName").value.trim();

        const patientId =
            document.getElementById("patientId").value.trim();

        const date =
            document.getElementById("prescriptionDate").value;

        const diagnosis =
            document.getElementById("diagnosis").value.trim();

        const instructions =
            document.getElementById("instructions").value.trim();


        let medicineHTML = "";

        const medicineBoxes =
            document.querySelectorAll(".medicine-box");


        medicineBoxes.forEach((box, index) => {

            const name =
                box.querySelector(".medicine-name").value.trim();

            const dosage =
                box.querySelector(".medicine-dosage").value.trim();

            const frequency =
                box.querySelector(".medicine-frequency").value;

            const duration =
                box.querySelector(".medicine-duration").value.trim();


            medicineHTML += `

                <div style="margin:20px 0;">

                    <h3>Medicine ${index + 1}</h3>

                    <p><strong>Name:</strong> ${escapeHTML(name)}</p>

                    <p><strong>Dosage:</strong> ${escapeHTML(dosage)}</p>

                    <p><strong>Frequency:</strong> ${escapeHTML(frequency)}</p>

                    <p><strong>Duration:</strong> ${escapeHTML(duration)}</p>

                </div>

            `;

        });


        const prescriptionID =
            "PRE-" + Date.now().toString().slice(-6);


        const generatedDetails = `

            <div style="margin-top:25px;">

                <p><strong>Prescription ID:</strong>
                    ${prescriptionID}
                </p>

                <p><strong>Patient Name:</strong>
                    ${escapeHTML(patientName)}
                </p>

                <p><strong>Patient ID:</strong>
                    ${escapeHTML(patientId)}
                </p>

                <p><strong>Date:</strong>
                    ${escapeHTML(date)}
                </p>

                <p><strong>Diagnosis:</strong>
                    ${escapeHTML(diagnosis)}
                </p>

                <hr style="margin:20px 0;">

                <h2>Prescribed Medicines</h2>

                ${medicineHTML}

                <hr style="margin:20px 0;">

                <h3>Additional Instructions</h3>

                <p>${escapeHTML(instructions || "No additional instructions.")}</p>

            </div>

        `;


        document.getElementById("generatedDetails").innerHTML =
            generatedDetails;


        document.getElementById("printArea").style.display = "block";

        document.getElementById("totalPrescriptions").textContent =
            parseInt(document.getElementById("totalPrescriptions").textContent) + 1;


        document.getElementById("printArea").scrollIntoView({
            behavior: "smooth"
        });

        alert("Prescription generated successfully! (Demo only)");

    });


    // Prevent user-entered HTML from being interpreted as markup
    function escapeHTML(value) {

        return String(value).replace(/[&<>"']/g, function(char) {

            return {
                "&": "&amp;",
                "<": "&lt;",
                ">": "&gt;",
                '"': "&quot;",
                "'": "&#039;"
            }[char];

        });

    }

</script>

</body>
</html>