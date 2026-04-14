<?php
session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location:login.php');
    exit;
}

$admin_user = $_SESSION['admin_user'];

// ── STATS ──
$total_students    = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$currently_sitin   = $pdo->query("SELECT COUNT(*) FROM sit_in_records WHERE status = 'active'")->fetchColumn();
$total_sitin       = $pdo->query("SELECT COUNT(*) FROM sit_in_records")->fetchColumn();

// ── FEEDBACK REPORTS ──
$feedbacks = $pdo->query("
    SELECT f.*, u.first_name, u.last_name, u.id_number, u.course,
           s.purpose, s.lab_number
    FROM feedback f
    JOIN users u ON f.user_id = u.id
    JOIN sit_in_records s ON f.sit_in_id = s.id
    ORDER BY f.created_at DESC
")->fetchAll();

$avg_rating    = count($feedbacks) ? round(array_sum(array_column($feedbacks, 'rating')) / count($feedbacks), 1) : 0;
$total_feedback = count($feedbacks);
$rating_counts  = [1=>0, 2=>0, 3=>0, 4=>0, 5=>0];
foreach ($feedbacks as $fb) $rating_counts[(int)$fb['rating']]++;

// ── ANNOUNCEMENTS ──
$announcements = $pdo->query("SELECT * FROM announcements ORDER BY created_at DESC LIMIT 10")->fetchAll();

// ── POST ANNOUNCEMENT ──
$ann_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['announcement'])) {
    $text = trim($_POST['announcement']);
    if (!empty($text)) {
        $stmt = $pdo->prepare("INSERT INTO announcements (content, created_at) VALUES (?, NOW())");
        $stmt->execute([$text]);
        $ann_msg = 'success';
        header('Location: admin_dashboard.php?tab=home&ann=1');
        exit;
    }
}

// ── SEARCH STUDENTS ──
$search_query   = trim($_GET['q'] ?? '');
$search_results = [];
if ($search_query !== '') {
    $like = "%$search_query%";
    // We use CONCAT to join first and last name so you can search "First Last" or "Last First"
    $stmt = $pdo->prepare("SELECT * FROM users 
                           WHERE id_number LIKE ? 
                           OR first_name LIKE ? 
                           OR last_name LIKE ? 
                           OR email LIKE ? 
                           OR course LIKE ? 
                           OR CONCAT(first_name, ' ', last_name) LIKE ?
                           OR CONCAT(last_name, ' ', first_name) LIKE ?
                           ORDER BY last_name ASC");
    
    // Pass the $like variable for every '?' placeholder (there are 7 now)
    $stmt->execute([$like, $like, $like, $like, $like, $like, $like]);
    $search_results = $stmt->fetchAll();
}

// ── ALL STUDENTS ──
$students = $pdo->query("SELECT * FROM users ORDER BY last_name ASC")->fetchAll();

// ── SIT-IN RECORDS ──
$sit_records = $pdo->query("
    SELECT s.*, u.first_name, u.last_name, u.id_number, u.course
    FROM sit_in_records s
    JOIN users u ON s.id_number = u.id_number 
    ORDER BY s.login_time DESC LIMIT 50
")->fetchAll();

// ── TIMEOUT ACTION ──
if (isset($_GET['timeout_id'])) {
    $tid = (int)$_GET['timeout_id'];

    // 1. Fetch the sit-in record to get the student's id_number
    $rec = $pdo->prepare("SELECT id_number FROM sit_in_records WHERE id = ? AND status = 'active'");
    $rec->execute([$tid]);
    $sit = $rec->fetch();

    // 2. Mark the sit-in as done
    $pdo->prepare("UPDATE sit_in_records SET status='completed', logout_time=NOW() WHERE id=?")->execute([$tid]);

    // 3. Decrement the student's remaining_sessions by 1 (minimum 0)
    if ($sit) {
        $pdo->prepare("
            UPDATE users
            SET remaining_sessions = GREATEST(remaining_sessions - 1, 0)
            WHERE id_number = ?
        ")->execute([$sit['id_number']]);
    }

    // 4. Redirect to the Sit-in Records tab
    header('Location: admin_dashboard.php?tab=records');
    exit;
}

// ── DELETE STUDENT ──
if (isset($_GET['delete_id'])) {
    $did = (int)$_GET['delete_id'];
    $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$did]);
    header('Location: admin_dashboard.php?tab=students');
    exit;
}

// ── RESET SESSIONS ──
if (isset($_GET['reset_sessions'])) {
    $pdo->exec("UPDATE users SET remaining_sessions = 30");
    header('Location: admin_dashboard.php?tab=students&reset=1');
    exit;
}

// ── ACTIVE TAB ──
$tab = $_GET['tab'] ?? 'home';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Admin Dashboard — UC CCS SIT Monitoring</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="adminDashboard.css"/>
</head>
<body>

<!-- NAVBAR -->
<nav>
  <a href="admin_dashboard.php" class="nav-brand">
    <img src="UClogo.png" alt="UC Logo">
    <span class="nav-title">CCS Admin Panel<br>SIT-IN Monitoring System</span>
  </a>
  <ul class="nav-links">
    <li><a href="admin_dashboard.php?tab=home"     class="<?= $tab==='home'     ? 'active':'' ?>">Home</a></li>
    <li><a href="admin_dashboard.php?tab=search"   class="<?= $tab==='search'   ? 'active':'' ?>">Search</a></li>
    <li><a href="admin_dashboard.php?tab=students" class="<?= $tab==='students' ? 'active':'' ?>">Students</a></li>
    <li><a href="admin_dashboard.php?tab=sitin"    class="<?= $tab==='sitin'    ? 'active':'' ?>">Sit-in</a></li>
    <li><a href="admin_dashboard.php?tab=records"  class="<?= $tab==='records'  ? 'active':'' ?>">View Sit-in Records</a></li>
    <li><a href="admin_dashboard.php?tab=feedback" class="<?= $tab==='feedback' ? 'active':'' ?>">Feedback Reports</a></li>
    <li><a href="admin_logout.php" class="btn-nav">Log out</a></li>
  </ul>
</nav>

<div class="admin-layout">

<!-- ════════════════════════════════
     HOME TAB
════════════════════════════════ -->
<?php if ($tab === 'home'): ?>
<div class="tab-content">

  <!-- Stats Row -->
  <div class="stats-row">
    <div class="stat-card">
      <div class="stat-icon purple">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
      </div>
      <div class="stat-info">
        <div class="stat-num"><?= $total_students ?></div>
        <div class="stat-label">Students Registered</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon gold">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/></svg>
      </div>
      <div class="stat-info">
        <div class="stat-num"><?= $currently_sitin ?></div>
        <div class="stat-label">Currently Sit-in</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon green">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
      </div>
      <div class="stat-info">
        <div class="stat-num"><?= $total_sitin ?></div>
        <div class="stat-label">Total Sit-in Sessions</div>
      </div>
    </div>
  </div>

  <!-- Two-column: Announcements + Quick Search -->
  <div class="home-grid">

    <!-- Announcements Panel -->
    <div class="panel">
      <div class="panel-header">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>
        Announcements
      </div>
      <div class="panel-body">
        <?php if (isset($_GET['ann'])): ?>
        <div class="alert-success-sm">✓ Announcement posted successfully.</div>
        <?php endif; ?>
        <form method="POST" action="admin_dashboard.php?tab=home" class="ann-form">
          <textarea name="announcement" placeholder="Write a new announcement..." rows="3"></textarea>
          <button type="submit" class="btn-gold">Post Announcement</button>
        </form>
        <div class="ann-divider">Posted Announcements</div>
        <div class="ann-list">
          <?php foreach ($announcements as $ann): ?>
          <div class="ann-item">
            <div class="ann-meta">CCS Admin | <?= date('Y-M-d', strtotime($ann['created_at'])) ?></div>
            <p><?= htmlspecialchars($ann['content']) ?></p>
          </div>
          <?php endforeach; ?>
          <?php if (empty($announcements)): ?>
          <div class="empty-state">No announcements yet.</div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Quick Search Panel -->
    <div class="panel">
      <div class="panel-header">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        Quick Student Search
      </div>
      <div class="panel-body">
        <form action="admin_dashboard.php" method="GET" class="search-form-inline">
          <input type="hidden" name="tab" value="search">
          <div class="search-bar-home">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" name="q" placeholder="Search by name, ID, course..." value="<?= htmlspecialchars($search_query) ?>">
            <button type="submit">Search</button>
          </div>
        </form>
        <div class="quick-actions">
          <a href="admin_dashboard.php?tab=students" class="quick-btn">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            All Students
          </a>
          <a href="admin_dashboard.php?tab=sitin" class="quick-btn">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/></svg>
            Current Sit-in
          </a>
          <a href="admin_dashboard.php?tab=records" class="quick-btn">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            View Records
          </a>
        </div>
      </div>
    </div>

  </div>
</div>

<!-- ════════════════════════════════
     SEARCH TAB
════════════════════════════════ -->
<?php elseif ($tab === 'search'): ?>
<div class="tab-content">
  <div class="page-title">
    <h2>Search Students</h2>
    <p>Find registered students by name, ID number, email, or course</p>
  </div>

  <?php if (isset($_GET['error']) && $_GET['error'] === 'no_sessions'): ?>
  <div class="alert-error-sm">✕ This student has no remaining sessions and cannot be sat in.</div>
  <?php endif; ?>

  <!-- PROMINENT SEARCH BAR -->
  <div class="search-hero">
    <form action="admin_dashboard.php" method="GET" class="search-hero-form">
      <input type="hidden" name="tab" value="search">
      <div class="search-hero-bar">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
        </svg>
        <input type="text" name="q" id="search-input" placeholder="Search by name, ID number, email, or course..." value="<?= htmlspecialchars($search_query) ?>" autofocus>
        <button type="submit" class="search-btn">Search</button>
        <?php if ($search_query): ?>
        <a href="admin_dashboard.php?tab=search" class="search-clear">✕ Clear</a>
        <?php endif; ?>
      </div>
    </form>
    <div class="search-hints">
      <span class="hint-pill">By ID Number</span>
      <span class="hint-pill">By Full Name</span>
      <span class="hint-pill">By Last Name</span>
      <span class="hint-pill">By First Name</span>
      <span class="hint-pill">By Email</span>
      <span class="hint-pill">By Course</span>
    </div>
  </div>

  <!-- RESULTS -->
  <?php if ($search_query !== ''): ?>
  <div class="panel">
    <div class="panel-header">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
      Search Results for "<?= htmlspecialchars($search_query) ?>" —
      <strong><?= count($search_results) ?> student<?= count($search_results) !== 1 ? 's' : '' ?> found</strong>
    </div>
    <div class="panel-body">
      <?php if (empty($search_results)): ?>
      <div class="empty-state large">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        <p>No students found matching "<strong><?= htmlspecialchars($search_query) ?></strong>"</p>
        <span>Try a different name, ID, or course</span>
      </div>
      <?php else: ?>
      <div class="result-cards">
        <?php foreach ($search_results as $s): ?>
        <div class="result-card" onclick="openSitInModal(<?= $s['id'] ?>, '<?= htmlspecialchars($s['id_number']) ?>', '<?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?>', <?= $s['remaining_sessions'] ?? 30 ?>)">
          <div class="result-avatar">
            <?php
              $pic = (!empty($s['profile_picture']) && file_exists('uploads/'.$s['profile_picture']))
                     ? 'uploads/'.$s['profile_picture'] : 'Studentlogo.png';
            ?>
            <img src="<?= htmlspecialchars($pic) ?>" alt="Avatar">
          </div>
          <div class="result-info">
            <div class="result-name"><?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?></div>
            <div class="result-meta">
              <span class="meta-badge id"><?= htmlspecialchars($s['id_number']) ?></span>
              <span class="meta-badge course"><?= htmlspecialchars($s['course']) ?></span>
              <span class="meta-badge year">Year <?= htmlspecialchars($s['course_level']) ?></span>
            </div>
            <div class="result-email"><?= htmlspecialchars($s['email']) ?></div>
          </div>
          <div class="result-sessions">
            <div class="sessions-num"><?= $s['remaining_sessions'] ?? 30 ?></div>
            <div class="sessions-lbl">sessions left</div>
          </div>
          <div class="result-actions">
            <button class="btn-sitin" onclick="event.stopPropagation(); openSitInModal(<?= $s['id'] ?>, '<?= htmlspecialchars($s['id_number']) ?>', '<?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?>', <?= $s['remaining_sessions'] ?? 30 ?>)">Sit In</button>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <?php else: ?>
  <div class="search-empty-state">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
    <h3>Search for a Student</h3>
    <p>Type a student's name, ID number, email address, or course in the search bar above to get started.</p>
  </div>
  <?php endif; ?>
</div>

<!-- ════════════════════════════════
     STUDENTS TAB
════════════════════════════════ -->
<?php elseif ($tab === 'students'): ?>
<div class="tab-content">
  <div class="page-title-row">
    <div class="page-title">
      <h2>Students Information</h2>
      <p>All registered students in the SIT-IN system</p>
    </div>
    <div class="title-actions">
      <a href="admin_dashboard.php?tab=students&reset_sessions=1" class="btn-outline" onclick="return confirm('Reset ALL student sessions to 30?')">Reset All Sessions</a>
    </div>
  </div>
  <?php if (isset($_GET['reset'])): ?>
  <div class="alert-success-sm">✓ All sessions have been reset to 30.</div>
  <?php endif; ?>

  <!-- Inline search -->
  <div class="table-toolbar">
    <div class="table-search">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
      <input type="text" id="table-filter" placeholder="Filter students..." oninput="filterTable()">
    </div>
  </div>

  <div class="panel">
    <div class="table-wrap">
      <table class="data-table" id="students-table">
        <thead>
          <tr>
            <th>ID Number</th>
            <th>Name</th>
            <th>Course</th>
            <th>Year</th>
            <th>Email</th>
            <th>Sessions Left</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($students as $s): ?>
          <tr>
            <td><span class="id-badge"><?= htmlspecialchars($s['id_number']) ?></span></td>
            <td class="name-cell">
              <?php
                $pic = (!empty($s['profile_picture']) && file_exists('uploads/'.$s['profile_picture']))
                       ? 'uploads/'.$s['profile_picture'] : 'Studentlogo.png';
              ?>
              <img src="<?= htmlspecialchars($pic) ?>" class="table-avatar" alt="">
              <?= htmlspecialchars($s['last_name'].', '.$s['first_name']) ?>
            </td>
            <td><?= htmlspecialchars($s['course']) ?></td>
            <td><?= htmlspecialchars($s['course_level']) ?></td>
            <td><?= htmlspecialchars($s['email']) ?></td>
            <td>
              <span class="session-badge <?= ($s['remaining_sessions'] ?? 30) <= 5 ? 'low' : '' ?>">
                <?= $s['remaining_sessions'] ?? 30 ?>
              </span>
            </td>
            <td class="actions-cell">
              <button class="btn-sm btn-sitin-sm" onclick="openSitInModal(<?= $s['id'] ?>, '<?= htmlspecialchars($s['id_number']) ?>', '<?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?>', <?= $s['remaining_sessions'] ?? 30 ?>)">Sit In</button>
              <a href="admin_edit_student.php?id=<?= $s['id'] ?>" class="btn-sm btn-edit">Edit</a>
              <a href="admin_dashboard.php?tab=students&delete_id=<?= $s['id'] ?>" class="btn-sm btn-delete" onclick="return confirm('Delete this student?')">Delete</a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ════════════════════════════════
     SIT-IN TAB
════════════════════════════════ -->
<?php elseif ($tab === 'sitin'): ?>
<div class="tab-content">
  <div class="page-title">
    <h2>Current Sit-in</h2>
    <p>Students currently checked in to the laboratory</p>
  </div>
  <div class="panel">
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Sit ID</th>
            <th>ID Number</th>
            <th>Name</th>
            <th>Purpose</th>
            <th>Lab</th>
            <th>Time In</th>
            <th>Session Used</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php
            $active = array_filter($sit_records, fn($r) => $r['status'] === 'active');
            foreach ($active as $r):
          ?>
          <tr>
            <td><span class="id-badge"><?= $r['id'] ?></span></td>
            <td><?= htmlspecialchars($r['id_number']) ?></td>
            <td><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></td>
            <td><?= htmlspecialchars($r['purpose']) ?></td>
            <td><?= htmlspecialchars($r['lab_number']) ?></td>
            <td><?= date('h:i A', strtotime($r['login_time'])) ?></td>
            <td><?= htmlspecialchars($r['session_used'] ?? 1) ?></td>
            <td><span class="status-badge active">Active</span></td>
            <td>
              <a href="admin_dashboard.php?tab=sitin&timeout_id=<?= $r['id'] ?>" class="btn-sm btn-timeout" onclick="return confirm('Time out this student?')">Time Out</a>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($active)): ?>
          <tr><td colspan="9" class="empty-cell">No students currently sitting in.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ════════════════════════════════
     RECORDS TAB
════════════════════════════════ -->
<?php elseif ($tab === 'records'): ?>
<div class="tab-content">
  <div class="page-title">
    <h2>Sit-in Records</h2>
    <p>Complete history of all sit-in sessions</p>
  </div>
  <?php if (isset($_GET['sitin'])): ?>
  <div class="alert-success-sm">✓ Student has been successfully sat in. Session recorded.</div>
  <?php endif; ?>
  <div class="panel">
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Sit ID</th>
            <th>ID Number</th>
            <th>Name</th>
            <th>Course</th>
            <th>Purpose</th>
            <th>Lab</th>
            <th>Time In</th>
            <th>Time Out</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($sit_records as $r): ?>
          <tr>
            <td><span class="id-badge"><?= $r['id'] ?></span></td>
            <td><?= htmlspecialchars($r['id_number']) ?></td>
            <td><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></td>
            <td><?= htmlspecialchars($r['course']) ?></td>
            <td><?= htmlspecialchars($r['purpose']) ?></td>
            <td><?= htmlspecialchars($r['lab_number']) ?></td>
            <td><?= date('M d Y h:i A', strtotime($r['login_time'])) ?></td>
            <td><?= $r['logout_time'] ? date('M d Y h:i A', strtotime($r['logout_time'])) : '—' ?></td>
            <td><span class="status-badge <?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($sit_records)): ?>
          <tr><td colspan="9" class="empty-cell">No records found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ════════════════════════════════
     FEEDBACK REPORTS TAB
════════════════════════════════ -->
<?php elseif ($tab === 'feedback'): ?>
<div class="tab-content">
  <div class="page-title">
    <h2>Feedback Reports</h2>
    <p>Student experience ratings and comments from completed sit-in sessions</p>
  </div>

  <style>
    .fb-summary-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 1rem;
      margin-bottom: 1.8rem;
    }
    .fb-summary-card {
      background: #fff;
      border-radius: 14px;
      padding: 1.4rem 1.5rem;
      box-shadow: 0 2px 12px rgba(74,30,138,0.08);
      display: flex;
      align-items: center;
      gap: 1rem;
    }
    .fb-summary-icon {
      width: 52px;
      height: 52px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      font-size: 1.5rem;
    }
    .fb-summary-icon.gold   { background: #fef9ec; }
    .fb-summary-icon.purple { background: #f3f0ff; }
    .fb-summary-icon.teal   { background: #ecfdf5; }
    .fb-summary-info .num { font-size: 1.7rem; font-weight: 700; color: #1e1b2e; line-height: 1; }
    .fb-summary-info .lbl { font-size: 0.78rem; color: #8b84a0; margin-top: 3px; }
    .fb-rating-panel {
      background: #fff;
      border-radius: 14px;
      padding: 1.5rem;
      box-shadow: 0 2px 12px rgba(74,30,138,0.08);
      margin-bottom: 1.8rem;
    }
    .fb-rating-panel h3 {
      font-family: 'Playfair Display', serif;
      font-size: 1rem;
      color: #1e1b2e;
      margin: 0 0 1.2rem;
    }
    .rating-bar-row {
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 10px;
    }
    .rating-bar-label { font-size: 0.82rem; color: #8b84a0; width: 40px; text-align: right; flex-shrink: 0; }
    .rating-bar-track { flex: 1; height: 10px; background: #f0eef8; border-radius: 999px; overflow: hidden; }
    .rating-bar-fill  { height: 100%; border-radius: 999px; background: linear-gradient(90deg, #4a1e8a, #8b5cf6); }
    .rating-bar-count { font-size: 0.78rem; color: #8b84a0; width: 28px; flex-shrink: 0; }
    .fb-cards-header  { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem; }
    .fb-cards-header h3 { font-family: 'Playfair Display', serif; font-size: 1rem; color: #1e1b2e; margin: 0; }
    .fb-count-pill { background: #f3f0ff; color: #4a1e8a; border-radius: 999px; padding: 3px 12px; font-size: 0.78rem; font-weight: 700; }
    .fb-cards-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1rem; }
    .fb-card {
      background: #fff;
      border-radius: 14px;
      padding: 1.3rem 1.4rem;
      box-shadow: 0 2px 12px rgba(74,30,138,0.07);
      border-left: 4px solid #4a1e8a;
      transition: transform 0.15s, box-shadow 0.15s;
    }
    .fb-card:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(74,30,138,0.13); }
    .fb-card-top { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 0.7rem; }
    .fb-card-name { font-weight: 700; font-size: 0.9rem; color: #1e1b2e; }
    .fb-card-meta { font-size: 0.75rem; color: #8b84a0; margin-top: 2px; }
    .fb-stars { color: #f5c842; font-size: 1rem; letter-spacing: 1px; flex-shrink: 0; }
    .fb-card-session { display: flex; gap: 6px; margin-bottom: 0.75rem; flex-wrap: wrap; }
    .fb-pill { background: #f3f0ff; color: #4a1e8a; border-radius: 999px; padding: 2px 10px; font-size: 0.72rem; font-weight: 600; }
    .fb-card-message { font-size: 0.85rem; color: #4a4560; line-height: 1.6; border-top: 1px solid #f0eef8; padding-top: 0.75rem; font-style: italic; }
    .fb-empty { text-align: center; padding: 4rem 2rem; color: #8b84a0; }
    .fb-empty svg { margin: 0 auto 1rem; display: block; opacity: 0.3; }
    .fb-empty h3 { font-size: 1.1rem; color: #4a4560; margin: 0 0 0.4rem; }
    .fb-empty p  { font-size: 0.85rem; margin: 0; }
  </style>

  <?php if ($total_feedback === 0): ?>
  <div class="fb-empty">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="64" height="64">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/>
    </svg>
    <h3>No feedback yet</h3>
    <p>Student feedback will appear here once they submit their session reviews.</p>
  </div>

  <?php else: ?>

  <div class="fb-summary-grid">
    <div class="fb-summary-card">
      <div class="fb-summary-icon gold">⭐</div>
      <div class="fb-summary-info">
        <div class="num"><?= $avg_rating ?><span style="font-size:1rem;color:#8b84a0;font-weight:400;"> / 5</span></div>
        <div class="lbl">Average Rating</div>
      </div>
    </div>
    <div class="fb-summary-card">
      <div class="fb-summary-icon purple">💬</div>
      <div class="fb-summary-info">
        <div class="num"><?= $total_feedback ?></div>
        <div class="lbl">Total Responses</div>
      </div>
    </div>
    <div class="fb-summary-card">
      <div class="fb-summary-icon teal">🏆</div>
      <div class="fb-summary-info">
        <div class="num"><?= $rating_counts[5] + $rating_counts[4] ?></div>
        <div class="lbl">Positive Reviews (4–5 ★)</div>
      </div>
    </div>
  </div>

  <div class="fb-rating-panel">
    <h3>Rating Distribution</h3>
    <?php for ($i = 5; $i >= 1; $i--): ?>
    <?php $pct = $total_feedback ? round($rating_counts[$i] / $total_feedback * 100) : 0; ?>
    <div class="rating-bar-row">
      <div class="rating-bar-label"><?= $i ?> ★</div>
      <div class="rating-bar-track">
        <div class="rating-bar-fill" style="width:<?= $pct ?>%"></div>
      </div>
      <div class="rating-bar-count"><?= $rating_counts[$i] ?></div>
    </div>
    <?php endfor; ?>
  </div>

  <div class="fb-cards-header">
    <h3>All Feedback</h3>
    <span class="fb-count-pill"><?= $total_feedback ?> review<?= $total_feedback !== 1 ? 's' : '' ?></span>
  </div>
  <div class="fb-cards-grid">
    <?php foreach ($feedbacks as $fb): ?>
    <div class="fb-card">
      <div class="fb-card-top">
        <div>
          <div class="fb-card-name"><?= htmlspecialchars($fb['first_name'] . ' ' . $fb['last_name']) ?></div>
          <div class="fb-card-meta"><?= htmlspecialchars($fb['id_number']) ?> · <?= htmlspecialchars($fb['course']) ?></div>
          <div class="fb-card-meta"><?= date('M d, Y h:i A', strtotime($fb['created_at'])) ?></div>
        </div>
        <div class="fb-stars">
          <?= str_repeat('★', (int)$fb['rating']) ?><?= str_repeat('☆', 5 - (int)$fb['rating']) ?>
        </div>
      </div>
      <div class="fb-card-session">
        <span class="fb-pill">📚 <?= htmlspecialchars($fb['purpose']) ?></span>
        <span class="fb-pill">🏛 Lab <?= htmlspecialchars($fb['lab_number']) ?></span>
      </div>
      <div class="fb-card-message">"<?= htmlspecialchars($fb['message']) ?>"</div>
    </div>
    <?php endforeach; ?>
  </div>

  <?php endif; ?>
</div>
<?php endif; ?>

</div><!-- end admin-layout -->

<!-- ════ SIT-IN MODAL ════ -->
<div id="sitin-modal" class="modal-overlay" style="display:none;">
  <div class="modal-box">
    <div class="modal-header">
      <h3>Sit In Form</h3>
      <button class="modal-close" onclick="closeModal()">✕</button>
    </div>
    <form method="POST" action="admin_process_sitin.php">
      <input type="hidden" name="user_id" id="modal-user-id">
      <div class="modal-field">
        <label>ID Number</label>
        <input type="text" id="modal-id" readonly>
      </div>
      <div class="modal-field">
        <label>Student Name</label>
        <input type="text" id="modal-name" readonly>
      </div>
      <div class="modal-field">
        <label>Purpose</label>
        <select name="purpose" required>
          <option value="">Select purpose</option>
          <option value="C Programming">C Programming</option>
          <option value="Java">Java</option>
          <option value="ASP.NET">ASP.NET</option>
          <option value="PHP">PHP</option>
          <option value="Research">Research</option>
          <option value="Database">Database</option>
          <option value="Other">Other</option>
        </select>
      </div>
      <div class="modal-field">
        <label>Lab</label>
        <select name="lab" required>
          <option value="">Select lab</option>
          <option value="524">Lab 524</option>
          <option value="526">Lab 526</option>
          <option value="528">Lab 528</option>
          <option value="530">Lab 530</option>
          <option value="542">Lab 542</option>
        </select>
      </div>
      <div class="modal-field">
        <label>Remaining Sessions</label>
        <input type="text" id="modal-sessions" readonly>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn-modal-close" onclick="closeModal()">Close</button>
        <button type="submit" class="btn-modal-sitin">Sit In</button>
      </div>
    </form>
  </div>
</div>

<footer>
  &copy; <?= date('Y') ?> University of Cebu — SIT-IN Monitoring System | Admin Panel
</footer>

<script>
// Table filter
function filterTable() {
  const q = document.getElementById('table-filter').value.toLowerCase();
  const rows = document.querySelectorAll('#students-table tbody tr');
  rows.forEach(r => {
    r.style.display = r.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
}

// Sit-in Modal
function openSitInModal(userId, idNum, name, sessions) {
  document.getElementById('modal-user-id').value = userId;
  document.getElementById('modal-id').value = idNum;
  document.getElementById('modal-name').value = name;
  document.getElementById('modal-sessions').value = sessions;
  document.getElementById('sitin-modal').style.display = 'flex';
}

function closeModal() {
  document.getElementById('sitin-modal').style.display = 'none';
}

document.getElementById('sitin-modal').addEventListener('click', function(e) {
  if (e.target === this) closeModal();
});
</script>

</body>
</html>