<?php
session_start();
require 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Fetch user data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

// Auto-create feedback table if it doesn't exist yet
$pdo->exec("CREATE TABLE IF NOT EXISTS feedback (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    sit_in_id  INT NOT NULL,
    user_id    INT NOT NULL,
    rating     TINYINT NOT NULL,
    message    TEXT NOT NULL,
    created_at DATETIME NOT NULL
)");

// Handle feedback submission
$feedback_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['feedback'])) {
    $sit_id   = (int) $_POST['sit_id'];
    $rating   = (int) $_POST['rating'];
    $feedback = trim($_POST['feedback']);

    if ($sit_id && $rating && !empty($feedback)) {
        $ins = $pdo->prepare("
            INSERT INTO feedback (sit_in_id, user_id, rating, message, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $ins->execute([$sit_id, $_SESSION['user_id'], $rating, $feedback]);
        $feedback_msg = 'success';
    }
}

// Fetch this student's sit-in history
$records = $pdo->prepare("
    SELECT s.id, s.purpose, s.lab_number, s.login_time, s.logout_time, s.status
    FROM sit_in_records s
    WHERE s.id_number = ?
    ORDER BY s.login_time DESC
");
$records->execute([$user['id_number']]);
$history = $records->fetchAll();

// Get sit IDs that already have feedback
$fb_check = $pdo->prepare("SELECT sit_in_id FROM feedback WHERE user_id = ?");
$fb_check->execute([$_SESSION['user_id']]);
$has_feedback = array_column($fb_check->fetchAll(), 'sit_in_id');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>History — UC CCS SIT Monitoring</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="dashboard.css">
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <style>
        /* ── Page Wrapper ── */
        .history-wrapper {
            padding: 100px 2.5rem 60px;
            max-width: 1200px;
            margin: 0 auto;
        }

        .page-heading {
            font-family: 'Playfair Display', serif;
            font-size: 2rem;
            color: var(--white);
            text-align: center;
            margin-bottom: 1.8rem;
            text-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }

        /* ── Table Card ── */
        .table-card {
            background: #fff;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 8px 32px rgba(0,0,0,0.15);
            animation: slideUp 0.5s ease both;
        }

        .table-card-header {
            background: var(--purple);
            color: #fff;
            padding: 1rem 1.5rem;
            font-weight: 600;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        .table-card-body {
            padding: 1.5rem;
        }

        /* ── DataTable Overrides ── */
        #historyTable_wrapper .dataTables_length select,
        #historyTable_wrapper .dataTables_filter input {
            border: 1.5px solid #DDD8EE;
            border-radius: 8px;
            padding: 0.4rem 0.7rem;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.85rem;
            color: var(--text);
            outline: none;
        }

        #historyTable_wrapper .dataTables_filter input:focus {
            border-color: var(--purple);
            box-shadow: 0 0 0 3px rgba(74,30,138,0.1);
        }

        #historyTable_wrapper .dataTables_length label,
        #historyTable_wrapper .dataTables_filter label {
            font-size: 0.85rem;
            color: var(--muted);
            font-family: 'DM Sans', sans-serif;
        }

        table#historyTable {
            width: 100% !important;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        table#historyTable thead th {
            background: var(--purple);
            color: #fff;
            font-size: 0.78rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 0.85rem 1rem;
            border: none;
        }

        table#historyTable thead th.sorting::after,
        table#historyTable thead th.sorting_asc::after,
        table#historyTable thead th.sorting_desc::after {
            color: var(--gold-lt);
        }

        table#historyTable tbody tr {
            transition: background 0.15s;
        }

        table#historyTable tbody tr:hover {
            background: #F7F5FF;
        }

        table#historyTable tbody td {
            padding: 0.85rem 1rem;
            font-size: 0.85rem;
            color: var(--text);
            border-bottom: 1px solid #F0EEF8;
            vertical-align: middle;
        }

        #historyTable_wrapper .dataTables_info {
            font-size: 0.8rem;
            color: var(--muted);
            margin-top: 0.8rem;
        }

        /* Pagination */
        #historyTable_wrapper .dataTables_paginate .paginate_button {
            border-radius: 6px !important;
            font-size: 0.82rem;
            color: var(--purple) !important;
            padding: 4px 10px !important;
        }

        #historyTable_wrapper .dataTables_paginate .paginate_button.current {
            background: var(--purple) !important;
            color: #fff !important;
            border: none !important;
        }

        #historyTable_wrapper .dataTables_paginate .paginate_button:hover:not(.current) {
            background: rgba(74,30,138,0.08) !important;
            color: var(--purple) !important;
            border: none !important;
        }

        /* ── Status Badges ── */
        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .badge-active  { background: #dcfce7; color: #16a34a; }
        .badge-done    { background: #ede9fe; color: #6d28d9; }

        /* ── Feedback Button ── */
        .btn-feedback {
            background: linear-gradient(135deg, var(--gold), #e0a820);
            color: var(--purple-dk);
            border: none;
            padding: 5px 14px;
            border-radius: 7px;
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
            font-family: 'DM Sans', sans-serif;
            transition: transform 0.15s, box-shadow 0.2s;
            box-shadow: 0 2px 8px rgba(201,149,42,0.3);
        }
        .btn-feedback:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 14px rgba(201,149,42,0.45);
        }
        .btn-feedback:disabled,
        .btn-done {
            background: #e2e8f0;
            color: #94a3b8;
            border: none;
            padding: 5px 14px;
            border-radius: 7px;
            font-size: 0.78rem;
            font-weight: 600;
            cursor: not-allowed;
            font-family: 'DM Sans', sans-serif;
        }

        /* ── Feedback Modal ── */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.5);
            z-index: 9999;
            align-items: center;
            justify-content: center;
        }
        .modal-overlay.show { display: flex; }

        .modal-box {
            background: #fff;
            border-radius: 20px;
            width: 90%;
            max-width: 480px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(0,0,0,0.2);
            animation: popIn 0.35s cubic-bezier(0.34,1.56,0.64,1) both;
        }
        @keyframes popIn {
            from { transform: scale(0.8); opacity: 0; }
            to   { transform: scale(1);   opacity: 1; }
        }

        .modal-header {
            background: var(--purple);
            color: #fff;
            padding: 1.1rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .modal-header h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.1rem;
        }
        .modal-close {
            background: transparent;
            border: none;
            color: rgba(255,255,255,0.75);
            font-size: 1.3rem;
            cursor: pointer;
            line-height: 1;
            transition: color 0.2s;
        }
        .modal-close:hover { color: #fff; }

        .modal-body { padding: 1.8rem 1.5rem; }

        .modal-body label {
            display: block;
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--muted);
            margin-bottom: 0.4rem;
        }

        .modal-body textarea {
            width: 100%;
            border: 1.5px solid #DDD8EE;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.88rem;
            color: var(--text);
            resize: vertical;
            min-height: 100px;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .modal-body textarea:focus {
            border-color: var(--purple);
            box-shadow: 0 0 0 3px rgba(74,30,138,0.1);
        }

        /* Star Rating */
        .star-group {
            display: flex;
            gap: 6px;
            margin-bottom: 1.2rem;
            flex-direction: row-reverse;
            justify-content: flex-end;
        }
        .star-group input { display: none; }
        .star-group label {
            font-size: 2rem;
            color: #d1d5db;
            cursor: pointer;
            transition: color 0.15s;
            text-transform: none;
            letter-spacing: 0;
            font-weight: 400;
            margin-bottom: 0;
        }
        .star-group input:checked ~ label,
        .star-group label:hover,
        .star-group label:hover ~ label {
            color: var(--gold);
        }

        .modal-footer {
            padding: 1rem 1.5rem 1.5rem;
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
        }

        .btn-cancel {
            background: #f1f5f9;
            color: var(--muted);
            border: none;
            padding: 0.6rem 1.2rem;
            border-radius: 8px;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.88rem;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-submit {
            background: linear-gradient(135deg, var(--purple), #6B32B8);
            color: #fff;
            border: none;
            padding: 0.6rem 1.4rem;
            border-radius: 8px;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.88rem;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 4px 14px rgba(74,30,138,0.3);
            transition: transform 0.15s, box-shadow 0.2s;
        }
        .btn-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(74,30,138,0.4);
        }

        /* ── Success Toast ── */
        .toast {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            background: #fff;
            border-left: 5px solid #22c55e;
            border-radius: 10px;
            padding: 1rem 1.4rem;
            box-shadow: 0 8px 32px rgba(0,0,0,0.15);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            z-index: 99999;
            animation: slideInRight 0.4s ease both;
            font-size: 0.88rem;
            color: var(--text);
            font-weight: 500;
        }
        .toast-icon { font-size: 1.3rem; }
        @keyframes slideInRight {
            from { transform: translateX(120%); opacity: 0; }
            to   { transform: translateX(0);    opacity: 1; }
        }
        .toast.hide {
            animation: slideOutRight 0.4s ease both;
        }
        @keyframes slideOutRight {
            from { transform: translateX(0);    opacity: 1; }
            to   { transform: translateX(120%); opacity: 0; }
        }
    </style>
</head>
<body>

<!-- NAVBAR -->
<nav>
    <a href="dashboard.php" class="nav-brand">
        <img src="UClogo.png" alt="UC Logo">
        <span class="nav-title">College of Computer Studies<br>SIT-IN Monitoring System</span>
    </a>
    <ul class="nav-links">
        <li><a href="dashboard.php">Home</a></li>
        <li><a href="edit_profile.php">Edit Profile</a></li>
        <li><a href="history.php" class="active">History</a></li>
        <li><a href="reservation.php">Reservation</a></li>
        <li><a href="logout.php" class="btn-nav">Log out</a></li>
    </ul>
</nav>

<!-- MAIN CONTENT -->
<div class="history-wrapper">
    <h1 class="page-heading">History Information</h1>

    <div class="table-card">
        <div class="table-card-header">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="18" height="18" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
            </svg>
            My Sit-in History
        </div>
        <div class="table-card-body">
            <table id="historyTable" class="display" style="width:100%">
                <thead>
                    <tr>
                        <th>ID Number</th>
                        <th>Name</th>
                        <th>Sit Purpose</th>
                        <th>Laboratory</th>
                        <th>Login</th>
                        <th>Logout</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $r): ?>
                    <tr>
                        <td><?= htmlspecialchars($user['id_number']) ?></td>
                        <td><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></td>
                        <td><?= htmlspecialchars($r['purpose']) ?></td>
                        <td>Lab <?= htmlspecialchars($r['lab_number']) ?></td>
                        <td><?= $r['login_time']  ? date('h:i A', strtotime($r['login_time']))  : '—' ?></td>
                        <td><?= $r['logout_time'] ? date('h:i A', strtotime($r['logout_time'])) : '—' ?></td>
                        <td><?= $r['login_time']  ? date('M d, Y', strtotime($r['login_time']))  : '—' ?></td>
                        <td>
                            <?php if ($r['status'] === 'active'): ?>
                                <span class="badge badge-active">Active</span>
                            <?php else: ?>
                                <span class="badge badge-done">Done</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($r['status'] === 'done' && !in_array($r['id'], $has_feedback)): ?>
                                <button class="btn-feedback"
                                    onclick="openFeedback(<?= $r['id'] ?>)">
                                    ★ Feedback
                                </button>
                            <?php elseif (in_array($r['id'], $has_feedback)): ?>
                                <span class="btn-done">✓ Submitted</span>
                            <?php else: ?>
                                <span class="btn-done">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($history)): ?>
                    <tr><td colspan="9" style="text-align:center; color:var(--muted); padding:2rem;">No sit-in history found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ── FEEDBACK MODAL ── -->
<div class="modal-overlay" id="feedbackModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Session Feedback</h3>
            <button class="modal-close" onclick="closeFeedback()">✕</button>
        </div>
        <form method="POST" action="history.php" id="feedbackForm">
            <input type="hidden" name="sit_id" id="modal-sit-id">
            <div class="modal-body">
                <label>How was your experience?</label>
                <div class="star-group">
                    <input type="radio" name="rating" id="s5" value="5"><label for="s5">★</label>
                    <input type="radio" name="rating" id="s4" value="4"><label for="s4">★</label>
                    <input type="radio" name="rating" id="s3" value="3"><label for="s3">★</label>
                    <input type="radio" name="rating" id="s2" value="2"><label for="s2">★</label>
                    <input type="radio" name="rating" id="s1" value="1"><label for="s1">★</label>
                </div>

                <label style="margin-top:0.4rem;">Your Feedback</label>
                <textarea name="feedback" placeholder="Tell us about your sit-in session — the lab, the equipment, the experience..." required></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeFeedback()">Cancel</button>
                <button type="submit" class="btn-submit">Submit Feedback</button>
            </div>
        </form>
    </div>
</div>

<!-- ── SUCCESS TOAST ── -->
<?php if ($feedback_msg === 'success'): ?>
<div class="toast" id="toast">
    <span class="toast-icon">✅</span>
    <span>Thank you! Your feedback has been submitted.</span>
</div>
<script>
    setTimeout(() => {
        const t = document.getElementById('toast');
        t.classList.add('hide');
        setTimeout(() => t.remove(), 400);
    }, 3500);
</script>
<?php endif; ?>

<footer>
    &copy; <?= date('Y') ?> University of Cebu — SIT-IN Monitoring System
</footer>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script>
    $(document).ready(function () {
        $('#historyTable').DataTable({
            order: [[6, 'desc']],
            pageLength: 10,
            language: {
                emptyTable: "No sit-in history found.",
                zeroRecords: "No matching records found."
            }
        });
    });

    function openFeedback(sitId) {
        document.getElementById('modal-sit-id').value = sitId;
        document.getElementById('feedbackModal').classList.add('show');
    }

    function closeFeedback() {
        document.getElementById('feedbackModal').classList.remove('show');
        document.getElementById('feedbackForm').reset();
    }

    // Close modal on overlay click
    document.getElementById('feedbackModal').addEventListener('click', function(e) {
        if (e.target === this) closeFeedback();
    });
</script>
</body>
</html>