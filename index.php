<?php
/**
 * Admin Dashboard: KPI Cards & Chart.js Analytics
 * Labour Link - Construction Workforce Management System
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth_guard.php';
sync_overdue_tasks($pdo);

// 1. KPI: Total registered workers & active workers
$workerStats = $pdo->query("
    SELECT
      COUNT(*) AS total_workers,
      SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_workers,
      SUM(CASE WHEN status = 'active' AND availability = 'assigned' THEN 1 ELSE 0 END) AS assigned_workers
    FROM workers
")->fetch();

$totalWorkers    = (int)($workerStats['total_workers'] ?? 0);
$activeWorkers   = (int)($workerStats['active_workers'] ?? 0);
$assignedWorkers = (int)($workerStats['assigned_workers'] ?? 0);

// 2. KPI: Today's Attendance (Present / Half-day / Absent / Not Marked among active workers)
$todayAtt = $pdo->query("
    SELECT
      SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_today,
      SUM(CASE WHEN a.status = 'half_day' THEN 1 ELSE 0 END) AS half_today,
      SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent_today
    FROM attendance a
    INNER JOIN workers w ON w.worker_id = a.worker_id
    WHERE a.attendance_date = CURDATE() AND w.status = 'active'
")->fetch();

$presentToday   = (int)($todayAtt['present_today'] ?? 0);
$halfToday      = (int)($todayAtt['half_today'] ?? 0);
$absentToday    = (int)($todayAtt['absent_today'] ?? 0);
$notMarkedToday = max(0, $activeWorkers - ($presentToday + $halfToday + $absentToday));

// 3. KPI: Tasks summary
$taskRows = $pdo->query("
    SELECT status, COUNT(*) AS cnt
    FROM tasks
    GROUP BY status
")->fetchAll();
$taskCounts = ['pending' => 0, 'in_progress' => 0, 'completed' => 0, 'delayed' => 0];
foreach ($taskRows as $tr) {
    $taskCounts[$tr['status']] = (int)$tr['cnt'];
}
$pendingTasksCount = $taskCounts['pending'];
$openTasksCount    = $taskCounts['pending'] + $taskCounts['in_progress'] + $taskCounts['delayed'];

// 4. KPI: Wages (Current Month total + overall Pending Wages)
$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');
$currWageStmt = $pdo->prepare('
    SELECT COALESCE(SUM(total_amount), 0) AS month_total
    FROM wages
    WHERE period_start >= ? AND period_end <= ?
');
$currWageStmt->execute([$monthStart, $monthEnd]);
$currentMonthWageExpense = (float)$currWageStmt->fetchColumn();

$pendingWages = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM wages WHERE payment_status = 'pending'")->fetchColumn();

// Chart 1: Attendance trend (last 7 days)
$attTrendRows = $pdo->query("
    SELECT attendance_date,
           SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_cnt,
           SUM(CASE WHEN status = 'half_day' THEN 1 ELSE 0 END) AS half_cnt,
           SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent_cnt
    FROM attendance
    WHERE attendance_date BETWEEN DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND CURDATE()
    GROUP BY attendance_date
    ORDER BY attendance_date ASC
")->fetchAll();

$attTrendByDate = [];
foreach ($attTrendRows as $r) {
    $attTrendByDate[$r['attendance_date']] = $r;
}
$trendLabels = [];
$trendPresent = [];
$trendHalf = [];
$trendAbsent = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $trendLabels[] = date('d M', strtotime($d));
    $trendPresent[] = (int)($attTrendByDate[$d]['present_cnt'] ?? 0);
    $trendHalf[]    = (int)($attTrendByDate[$d]['half_cnt'] ?? 0);
    $trendAbsent[]  = (int)($attTrendByDate[$d]['absent_cnt'] ?? 0);
}

// Chart 2: Workers per Category (Doughnut)
$catDistRows = $pdo->query('
    SELECT c.category_name, COUNT(w.worker_id) AS cnt
    FROM categories c
    LEFT JOIN workers w ON w.category_id = c.category_id
    GROUP BY c.category_id, c.category_name
    ORDER BY cnt DESC, c.category_name ASC
')->fetchAll();
$catLabels = array_column($catDistRows, 'category_name');
$catCounts = array_map('intval', array_column($catDistRows, 'cnt'));

// Chart 3: Task Status Distribution
$taskLabels = ['Pending', 'In Progress', 'Completed', 'Delayed'];
$taskValues = [
    $taskCounts['pending'],
    $taskCounts['in_progress'],
    $taskCounts['completed'],
    $taskCounts['delayed'],
];

// Chart 4: Monthly Wage Expense (Last 6 months)
$monthlyWageRows = $pdo->query("
    SELECT DATE_FORMAT(period_start, '%Y-%m') AS ym,
           DATE_FORMAT(period_start, '%b %Y') AS label,
           SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END) AS paid_amt,
           SUM(CASE WHEN payment_status = 'pending' THEN total_amount ELSE 0 END) AS pending_amt
    FROM wages
    WHERE period_start >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
    GROUP BY ym, label
    ORDER BY ym ASC
")->fetchAll();
$wageMonthLabels = array_column($monthlyWageRows, 'label');
$wagePaidData    = array_map('floatval', array_column($monthlyWageRows, 'paid_amt'));
$wagePendingData = array_map('floatval', array_column($monthlyWageRows, 'pending_amt'));

// Attention list: Delayed tasks & Ongoing projects
$delayedTasksList = $pdo->query("
    SELECT t.task_id, t.title, t.deadline, p.project_name, w.worker_id, w.worker_code, w.full_name
    FROM tasks t
    INNER JOIN projects p ON p.project_id = t.project_id
    INNER JOIN workers w ON w.worker_id = t.worker_id
    WHERE t.status = 'delayed'
    ORDER BY t.deadline ASC
    LIMIT 6
")->fetchAll();

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-4">
    <div class="card kpi-card h-100">
      <div class="card-body d-flex justify-content-between align-items-start">
        <div>
          <div class="text-muted small fw-semibold">Total Registered Workers</div>
          <div class="h2 fw-bold my-1"><?= $totalWorkers ?></div>
          <div class="small text-muted"><?= $activeWorkers ?> active &bull; <?= $totalWorkers - $activeWorkers ?> inactive</div>
        </div>
        <span class="kpi-icon"><i class="bi bi-people-fill"></i></span>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-4">
    <div class="card kpi-card h-100">
      <div class="card-body d-flex justify-content-between align-items-start">
        <div>
          <div class="text-muted small fw-semibold">Workers Currently Assigned</div>
          <div class="h2 fw-bold my-1 text-primary"><?= $assignedWorkers ?></div>
          <div class="small text-muted">Deployed across active / planned sites</div>
        </div>
        <span class="kpi-icon"><i class="bi bi-hard-hat"></i><i class="bi bi-building-fill"></i></span>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-4">
    <div class="card kpi-card h-100">
      <div class="card-body d-flex justify-content-between align-items-start">
        <div>
          <div class="text-muted small fw-semibold">Today's Attendance</div>
          <div class="h4 fw-bold my-1">
            <span class="text-success"><?= $presentToday + $halfToday ?>P</span> /
            <span class="text-danger"><?= $absentToday ?>A</span> /
            <span class="text-secondary"><?= $notMarkedToday ?>NM</span>
          </div>
          <div class="small text-muted">
            Present: <?= $presentToday ?><?= $halfToday > 0 ? " (+{$halfToday} half)" : '' ?>, Absent: <?= $absentToday ?>, Not Marked: <?= $notMarkedToday ?>
          </div>
        </div>
        <span class="kpi-icon"><i class="bi bi-calendar-check-fill"></i></span>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-4">
    <div class="card kpi-card h-100">
      <div class="card-body d-flex justify-content-between align-items-start">
        <div>
          <div class="text-muted small fw-semibold">Pending Tasks</div>
          <div class="h2 fw-bold my-1"><?= $pendingTasksCount ?> <span class="fs-6 text-muted fw-normal">/ <?= $openTasksCount ?> open</span></div>
          <div class="small">
            <span class="text-danger fw-semibold"><?= $taskCounts['delayed'] ?> delayed</span> &bull;
            <span class="text-info fw-semibold"><?= $taskCounts['in_progress'] ?> in progress</span>
          </div>
        </div>
        <span class="kpi-icon"><i class="bi bi-list-task"></i></span>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-4">
    <div class="card kpi-card h-100">
      <div class="card-body d-flex justify-content-between align-items-start">
        <div>
          <div class="text-muted small fw-semibold">Wage Expense (<?= date('M Y') ?>)</div>
          <div class="h3 fw-bold my-1"><?= e(format_inr($currentMonthWageExpense)) ?></div>
          <div class="small text-muted">Current month recorded payroll</div>
        </div>
        <span class="kpi-icon"><i class="bi bi-currency-rupee"></i></span>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-4">
    <div class="card kpi-card h-100">
      <div class="card-body d-flex justify-content-between align-items-start">
        <div>
          <div class="text-muted small fw-semibold">Pending Wages</div>
          <div class="h3 fw-bold my-1 text-warning"><?= e(format_inr($pendingWages)) ?></div>
          <div class="small"><a href="<?= e(url('wages/index.php?payment_status=pending')) ?>" class="text-decoration-none">Review unpaid records &rarr;</a></div>
        </div>
        <span class="kpi-icon"><i class="bi bi-wallet2"></i></span>
      </div>
    </div>
  </div>
</div>

<!-- Charts Row 1 -->
<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-graph-up text-accent me-2"></i>Attendance Trend (Last 7 Days)</span>
        <a href="<?= e(url('attendance/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Mark Today</a>
      </div>
      <div class="card-body">
        <canvas id="attendanceTrendChart" height="115"></canvas>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-pie-chart-fill text-accent me-2"></i>Workers by Category</div>
      <div class="card-body d-flex align-items-center justify-content-center">
        <canvas id="categoryDoughnutChart" height="220"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- Charts Row 2 -->
<div class="row g-4 mb-4">
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clipboard2-data-fill text-accent me-2"></i>Task Status Distribution</span>
        <a href="<?= e(url('tasks/index.php')) ?>" class="btn btn-sm btn-outline-secondary">All Tasks</a>
      </div>
      <div class="card-body d-flex align-items-center justify-content-center">
        <canvas id="taskStatusChart" height="200"></canvas>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-bar-chart-fill text-accent me-2"></i>Monthly Wage Expense (INR)</span>
        <a href="<?= e(url('wages/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Payroll</a>
      </div>
      <div class="card-body">
        <canvas id="monthlyWageChart" height="140"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- Delayed Tasks Spotlight -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>Delayed Tasks Requiring Attention</span>
    <a href="<?= e(url('tasks/index.php?status=delayed')) ?>" class="btn btn-sm btn-outline-danger">View All Delayed</a>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>Task</th>
          <th>Project</th>
          <th>Worker</th>
          <th>Deadline</th>
          <th class="text-end">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($delayedTasksList)): ?>
          <tr><td colspan="5" class="text-center text-muted py-3">No delayed tasks right now.</td></tr>
        <?php else: ?>
          <?php foreach ($delayedTasksList as $dt): ?>
            <tr>
              <td class="fw-semibold"><?= e($dt['title']) ?></td>
              <td><?= e($dt['project_name']) ?></td>
              <td>
                <a href="<?= e(url('workers/profile.php?id=' . (int)$dt['worker_id'])) ?>" class="text-decoration-none">
                  <span class="fw-bold text-accent"><?= e($dt['worker_code']) ?></span> <?= e($dt['full_name']) ?>
                </a>
              </td>
              <td class="text-danger fw-semibold"><?= e(format_date($dt['deadline'])) ?></td>
              <td class="text-end">
                <a href="<?= e(url('tasks/edit.php?id=' . (int)$dt['task_id'])) ?>" class="btn btn-sm btn-outline-primary">Update</a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  // 1. Attendance Trend (Last 7 Days)
  new Chart(document.getElementById('attendanceTrendChart'), {
    type: 'bar',
    data: {
      labels: <?= json_encode($trendLabels) ?>,
      datasets: [
        { label: 'Present',  data: <?= json_encode($trendPresent) ?>, backgroundColor: '#16a34a', borderRadius: 4 },
        { label: 'Half Day', data: <?= json_encode($trendHalf) ?>,    backgroundColor: '#f59e0b', borderRadius: 4 },
        { label: 'Absent',   data: <?= json_encode($trendAbsent) ?>,  backgroundColor: '#dc2626', borderRadius: 4 }
      ]
    },
    options: {
      responsive: true,
      scales: {
        x: { stacked: true },
        y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } }
      },
      plugins: { legend: { position: 'bottom' } }
    }
  });

  // 2. Workers per Category (Doughnut)
  new Chart(document.getElementById('categoryDoughnutChart'), {
    type: 'doughnut',
    data: {
      labels: <?= json_encode($catLabels) ?>,
      datasets: [{
        data: <?= json_encode($catCounts) ?>,
        backgroundColor: ['#f97316', '#0f172a', '#2563eb', '#16a34a', '#eab308', '#64748b', '#9333ea']
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { position: 'bottom' } }
    }
  });

  // 3. Task Status Distribution
  new Chart(document.getElementById('taskStatusChart'), {
    type: 'doughnut',
    data: {
      labels: <?= json_encode($taskLabels) ?>,
      datasets: [{
        data: <?= json_encode($taskValues) ?>,
        backgroundColor: ['#f59e0b', '#0ea5e9', '#16a34a', '#dc2626']
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { position: 'bottom' } }
    }
  });

  // 4. Monthly Wage Expense (Bar)
  new Chart(document.getElementById('monthlyWageChart'), {
    type: 'bar',
    data: {
      labels: <?= json_encode($wageMonthLabels) ?>,
      datasets: [
        { label: 'Paid (₹)',    data: <?= json_encode($wagePaidData) ?>,    backgroundColor: '#16a34a', borderRadius: 4 },
        { label: 'Pending (₹)', data: <?= json_encode($wagePendingData) ?>, backgroundColor: '#f97316', borderRadius: 4 }
      ]
    },
    options: {
      responsive: true,
      scales: {
        x: { stacked: true },
        y: { stacked: true, beginAtZero: true }
      },
      plugins: { legend: { position: 'bottom' } }
    }
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
