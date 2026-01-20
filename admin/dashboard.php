<?php
// Dashboard: Global statistics, charts, and reports
if (session_status() === PHP_SESSION_NONE) session_start();
include __DIR__ . '/header.php';
include __DIR__ . '/sidebar.php';

// Database connection
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
if ($conn->connect_errno) {
  die("Database connection failed: " . $conn->connect_error);
}

// Initialize stats
$total_pools = 0;
$total_members = 0;
$total_earnings = 0;
$active_members = 0;
$branches = [];

// Fetch branch list and count
$result_pools = $conn->query("SELECT id, name FROM swimming_pools ORDER BY name");
if ($result_pools) {
  $total_pools = $result_pools->num_rows;
  while ($row = $result_pools->fetch_assoc()) {
    $branches[] = $row;
  }
}

// Fetch member counts
if ($res = $conn->query("SELECT COUNT(id) as cnt FROM members")) {
  $total_members = (int)$res->fetch_assoc()['cnt'];
}
if ($res = $conn->query("SELECT COUNT(id) as cnt FROM members WHERE status='active'")) {
  $active_members = (int)$res->fetch_assoc()['cnt'];
}

// Earnings per branch data
$earnings_data = [];
$sql = "
    SELECT p.name AS pool_name, COALESCE(SUM(t.paid),0) AS total
    FROM swimming_pools p
    LEFT JOIN (
        SELECT pool_id, paid_fee AS paid FROM members
        UNION ALL
        SELECT pool_id, paid_fee AS paid FROM renewals
    ) t ON p.id = t.pool_id
    GROUP BY p.name
";
if ($res = $conn->query($sql)) {
  while ($row = $res->fetch_assoc()) {
    $earnings_data[] = $row;
    $total_earnings += $row['total'];
  }
}

// Members per branch data
$members_data = [];
$sql2 = "
    SELECT p.name AS pool_name, COUNT(m.id) AS count
    FROM swimming_pools p
    LEFT JOIN members m ON p.id = m.pool_id
    GROUP BY p.name
";
if ($res = $conn->query($sql2)) {
  while ($row = $res->fetch_assoc()) {
    $members_data[] = $row;
  }
}

$conn->close();
?>

<style>
  .info-box-link {
    text-decoration: none;
    color: inherit;
  }

  .info-box {
    transition: transform .2s, box-shadow .2s;
  }

  .info-box:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
  }
</style>

<div class="content-wrapper">
  <div class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-6">
          <h1 class="m-0">Global Dashboard</h1>
        </div>
        <div class="col-sm-6 text-right">
          <a href="add-branch.php" class="btn btn-primary"><i class="fas fa-plus"></i> Add New Branch</a>
        </div>
      </div>
    </div>
  </div>

  <section class="content">
    <div class="container-fluid">
      <div class="row">
        <?php foreach (
          [
            ['text' => 'Total Branches', 'number' => $total_pools, 'icon' => 'fas fa-building', 'link' => 'manage-branch.php'],
            ['text' => 'Total Members', 'number' => $total_members, 'icon' => 'fas fa-users', 'link' => 'view-all-members.php'],
            ['text' => 'Active Members', 'number' => $active_members, 'icon' => 'fas fa-user-check', 'link' => 'view-all-members.php?status=active'],
            ['text' => 'Total Revenue', 'number' => number_format($total_earnings), 'icon' => 'fas fa-rupee-sign', 'link' => '#reports']
          ] as $box
        ): ?>
          <div class="col-12 col-sm-6 col-md-3">
            <a href="<?= $box['link'] ?>" class="info-box-link">
              <div class="info-box mb-3">
                <span class="info-box-icon bg-info elevation-1"><i class="<?= $box['icon'] ?>"></i></span>
                <div class="info-box-content">
                  <span class="info-box-text"><?= $box['text'] ?></span>
                  <span class="info-box-number"><?= $box['number'] ?></span>
                </div>
              </div>
            </a>
          </div>
        <?php endforeach; ?>
      </div>

      

      <!-- Detailed Data Tables -->
      <div class="row" id="reports">
        <div class="col-12">
          <div class="card">
            <div class="card-header">
              <h3 class="card-title">Earnings Detail</h3>
            </div>
            <div class="card-body table-responsive">
              <table class="table table-bordered">
                <thead>
                  <tr>
                    <th>Branch</th>
                    <th class="text-right">Earnings</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($earnings_data as $e): ?>
                    <tr>
                      <td><?= htmlspecialchars($e['pool_name'], ENT_QUOTES) ?></td>
                      <td class="text-right">₹<?= number_format($e['total'], 2) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="col-12">
          <div class="card">
            <div class="card-header">
              <h3 class="card-title">Members Detail</h3>
            </div>
            <div class="card-body table-responsive">
              <table class="table table-bordered">
                <thead>
                  <tr>
                    <th>Branch</th>
                    <th class="text-right">Members</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($members_data as $m): ?>
                    <tr>
                      <td><?= htmlspecialchars($m['pool_name'], ENT_QUOTES) ?></td>
                      <td class="text-right"><?= $m['count'] ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

    </div>
  </section>
</div>

<?php include __DIR__ . '/../footer.php'; ?>

<script>
  document.addEventListener('DOMContentLoaded', function() {
    const earnLabels = <?= json_encode(array_column($earnings_data, 'pool_name')) ?>;
    const earnData = <?= json_encode(array_column($earnings_data, 'total')) ?>;
    const memLabels = <?= json_encode(array_column($members_data, 'pool_name')) ?>;
    const memData = <?= json_encode(array_column($members_data, 'count')) ?>;

    const ctxE = document.getElementById('earningsChart').getContext('2d');
    new Chart(ctxE, {
      type: 'bar',
      data: {
        labels: earnLabels,
        datasets: [{
          label: 'Earnings',
          data: earnData
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false
      }
    });

    const ctxM = document.getElementById('membersChart').getContext('2d');
    new Chart(ctxM, {
      type: 'doughnut',
      data: {
        labels: memLabels,
        datasets: [{
          data: memData
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false
      }
    });
  });
</script>