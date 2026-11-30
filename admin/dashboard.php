<?php
require_once 'config/admin_config.php';
requireAdminLogin();

$conn = getDBConnection();

// Get statistics
$stats = [];

// Total users
$result = $conn->query("SELECT COUNT(*) as total FROM users WHERE status = 'active'");
$stats['total_users'] = $result->fetch_assoc()['total'];

// Total verifications
$result = $conn->query("SELECT SUM(nin_verifications) as nin, SUM(phone_verifications) as phone, SUM(demographic_verifications) as demo FROM users");
$verifications = $result->fetch_assoc();
$stats['total_verifications'] = array_sum($verifications);

// Total funds (sum of all account balances)
$result = $conn->query("SELECT SUM(balance) as total FROM accounts");
$stats['total_funds'] = $result->fetch_assoc()['total'] ?? 0;

// Recent transactions
$recent_transactions = $conn->query("
    SELECT t.*, u.email, u.full_name, u.org_name 
    FROM transactions t 
    JOIN users u ON t.user_id = u.id 
    ORDER BY t.created_at DESC 
    LIMIT 10
");

// Recent users
$recent_users = $conn->query("
    SELECT * FROM users 
    ORDER BY created_at DESC 
    LIMIT 10
");

// ─── RandaVerify Provider Wallet Balance ─────────────────────────────
$randaWallet   = null;
$randaBalance  = null;
$randaCurrency = 'NGN';

if (function_exists('getRandaVerifyWalletBalance')) {
    $forceRefresh = isset($_GET['refresh_wallet']) && $_GET['refresh_wallet'] === '1';
    $cacheKey     = 'randa_wallet_admin';

    // 2-minute session cache (refresh button bypasses it)
    if (
        !$forceRefresh &&
        isset($_SESSION[$cacheKey]) &&
        (time() - $_SESSION[$cacheKey]['ts']) < 120
    ) {
        $randaWallet = $_SESSION[$cacheKey]['result'];
    } else {
        $randaWallet = getRandaVerifyWalletBalance($forceRefresh);
        if ($randaWallet['status'] === 'success') {
            error_log('WALLET RAW: ' . json_encode($randaWallet['data']));
            $_SESSION[$cacheKey] = ['ts' => time(), 'result' => $randaWallet];
        }
    }

    // Extract a numeric balance — the exact key is confirmed in Step 4
    if ($randaWallet['status'] === 'success') {
        error_log('WALLET RAW: ' . json_encode($randaWallet['data']));
        $d = $randaWallet['data'];
        $randaBalance  = $d['balance']
                      ?? $d['wallet_balance']
                      ?? $d['units']
                      ?? $d['data']['balance']
                      ?? null;
        $randaCurrency = $d['currency']
                      ?? $d['data']['currency']
                      ?? 'NGN';
    }
}
// ─────────────────────────────────────────────────────────────────────

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Prestigious ICT Verifier Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    /* ===== Body ===== */
    body {
        background: #c0c0c0; /* silver */
        background: linear-gradient(135deg, #d3d3d3 0%, #c0c0c0 100%);
        min-height: 100vh;
        font-family: 'Segoe UI', Tahoma, sans-serif;
        color: #0a1a2f;
    }

    /* ===== Top Navigation (Dark Blue → Cyan) ===== */
    .navbar-top {
        background: linear-gradient(90deg, #0a1a2f 0%, #0d3b66 50%, #00b4d8 100%);
        box-shadow: 0 2px 15px rgba(0, 0, 0, 0.35);
      
    }
    .navbar-top .navbar-brand,
    .navbar-top .nav-link {
        color: #e0f7ff;
        font-weight: 500;
        transition: color 0.3s ease;
    }
    .navbar-top .nav-link:hover {
        color: #00e5ff;
        text-shadow: 0 0 8px rgba(0, 229, 255, 0.7);
    }

    /* ===== Sidebar (Dark Blue → Cyan gradient) ===== */
    .sidebar {
        min-height: 100vh;
        background: linear-gradient(180deg, #0a1a2f 0%, #0d3b66 60%, #00b4d8 100%);
        box-shadow: 3px 0 15px rgba(0, 0, 0, 0.25);
        
    }

    .sidebar .nav-link {
        color: rgba(224, 247, 255, 0.85);
        padding: 12px 20px;
        margin: 6px 10px;
        border-radius: 8px;
        font-weight: 500;
        transition: all 0.3s ease;
    }

    .sidebar .nav-link:hover {
        background: rgba(0, 229, 255, 0.18);
        color: #00e5ff;
        transform: translateX(5px);
        box-shadow: inset 3px 0 0 #00e5ff;
    }

    .sidebar .nav-link.active {
        background: linear-gradient(90deg, rgba(0, 180, 216, 0.4), rgba(0, 229, 255, 0.15));
        color: #ffffff;
        border-left: 4px solid #00e5ff;
        box-shadow: 0 0 12px rgba(0, 229, 255, 0.5);
    }

    .sidebar .nav-link i {
        margin-right: 12px;
        color: #00e5ff;
    }

    /* ===== Stat Cards (White) ===== */
    .stat-card {
        background: #ffffff;
        border-radius: 12px;
        padding: 22px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.12);
        margin-bottom: 20px;
        position: relative;
        overflow: hidden;
        border-top: 4px solid #00b4d8;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }

    .stat-card:hover {
        transform: translateY(-6px);
        box-shadow: 0 10px 25px rgba(0, 180, 216, 0.35);
    }

    .stat-card h3,
    .stat-card h5 {
        color: #0a1a2f;
        font-weight: 600;
    }

    .stat-card p {
        color: #4a5568;
    }

    .stat-icon {
        font-size: 42px;
        opacity: 0.15;
        position: absolute;
        right: 20px;
        top: 20px;
        color: #00b4d8;
    }
      /* ===== RandaVerify Provider Wallet Banner ===== */
.provider-wallet-card {
    background: linear-gradient(135deg, #0a1a2f 0%, #0d3b66 55%, #00b4d8 100%);
    color: #e0f7ff;
    border-radius: 16px;
    padding: 24px 28px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 18px;
    box-shadow: 0 8px 28px rgba(0, 180, 216, 0.35);
    border-left: 5px solid #00e5ff;
}

.provider-wallet-label {
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: #00e5ff;
    margin-bottom: 4px;
}

.provider-wallet-balance {
    font-size: 34px;
    font-weight: 800;
    color: #ffffff;
    letter-spacing: 0.5px;
    line-height: 1.1;
}

.provider-wallet-meta {
    font-size: 12px;
    color: rgba(224, 247, 255, 0.75);
    display: inline-block;
    margin-top: 6px;
}

.provider-wallet-meta.text-warning { color: #ffd166 !important; }
.provider-wallet-meta.text-danger  { color: #ff8a8a !important; }

.provider-wallet-card .btn-light {
    background: #ffffff;
    color: #0a1a2f;
    border: none;
    padding: 10px 18px;
    border-radius: 10px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
    transition: transform 0.2s ease;
}
.provider-wallet-card .btn-light:hover {
    transform: translateY(-2px);
    background: #e0f7ff;
}

    /* ===== Scrollbar (optional, nice touch) ===== */
    ::-webkit-scrollbar { width: 10px; }
    ::-webkit-scrollbar-track { background: #d3d3d3; }
    ::-webkit-scrollbar-thumb {
        background: linear-gradient(180deg, #0d3b66, #00b4d8);
        border-radius: 5px;
    }
    ::-webkit-scrollbar-thumb:hover { background: #00e5ff; }
</style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-2 p-0 sidebar">
                <div class="text-center py-4">
                   <div class="logo-icon">
              <img 
                src="../company_logo.jpg" 
                alt="Company Logo"
                style="
                    width:150px;
                    height:100px;
                    object-fit:auto;
                    border-radius:20px;
                    padding:9px;
                    background:#fff;
                    box-shadow:0 2px 8px rgba(0,0,0,0.15);
                    border:2px solid #112b4f;
                "
                >
        
        
        </div>
          <h5 class="text-white mt-2">PRverify Service</h5>
                    <small class="text-white-50">Admin Panel</small>
                </div>
                <nav class="nav flex-column">
                    <a class="nav-link active" href="dashboard.php">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                    <a class="nav-link" href="users.php">
                        <i class="fas fa-users"></i> Users
                    </a>
                    <a class="nav-link" href="verifications.php">
                        <i class="fas fa-check-circle"></i> Verifications
                    </a>
                    <a class="nav-link" href="transactions.php">
                        <i class="fas fa-money-bill-wave"></i> Transactions
                    </a>
                    <a class="nav-link" href="settings.php">
                        <i class="fas fa-cog"></i> Settings
                    </a>
                    <a class="nav-link" href="logout.php">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </nav>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-10 p-0">
                <nav class="navbar navbar-top navbar-expand-lg px-4">
                    <div class="container-fluid">
                        <span class="navbar-brand">Welcome, <?php echo $_SESSION['admin_fullname']; ?></span>
                        <div class="ms-auto">
                            <span class="badge bg-info"><?php echo $_SESSION['admin_role']; ?></span>
                        </div>
                    </div>
                </nav>
                
                <div class="p-4">
                    <h3>Dashboard Overview</h3>
                    
                    <!-- Statistics Cards -->
                    <div class="row mt-4">
                        <div class="col-md-3">
                            <div class="stat-card position-relative">
                                <h6>Total Users</h6>
                                <h3><?php echo number_format($stats['total_users']); ?></h3>
                                <i class="fas fa-users stat-icon"></i>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card position-relative">
                                <h6>Total Verifications</h6>
                                <h3><?php echo number_format($stats['total_verifications']); ?></h3>
                                <i class="fas fa-check-circle stat-icon"></i>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card position-relative">
                                <h6>Total Funds</h6>
                                <h3>₦<?php echo number_format($stats['total_funds'], 2); ?></h3>
                                <i class="fas fa-money-bill stat-icon"></i>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card position-relative">
                                <h6>Average Balance</h6>
                                <h3>₦<?php echo $stats['total_users'] > 0 ? number_format($stats['total_funds'] / $stats['total_users'], 2) : '0'; ?></h3>
                                <i class="fas fa-chart-line stat-icon"></i>
                            </div>
                        </div>
                    </div>


                    <!-- ─── RandaVerify Provider Wallet Banner ─────────────────────── -->
<div class="provider-wallet-card">
    <div>
        <div class="provider-wallet-label">
            <i class="fas fa-cloud"></i>&nbsp; RandaVerify Provider Wallet
        </div>
        <div class="provider-wallet-balance">
            <?php if ($randaBalance !== null): ?>
                <?= htmlspecialchars($randaCurrency) ?> <?= number_format((float)$randaBalance, 2) ?>
            <?php else: ?>
                — unavailable —
            <?php endif; ?>
        </div>

        <?php if ($randaWallet && $randaWallet['status'] === 'success'): ?>
            <small class="provider-wallet-meta">
                Last checked: <?= date('d M Y, H:i:s') ?>
            </small>
        <?php elseif ($randaWallet && $randaWallet['status'] === 'require_password_change'): ?>
            <small class="provider-wallet-meta text-warning">
                <i class="fas fa-exclamation-triangle"></i>
                RandaVerify password change pending — visit the verification page to set it.
            </small>
        <?php elseif ($randaWallet): ?>
            <small class="provider-wallet-meta text-danger">
                <i class="fas fa-times-circle"></i>
                <?= htmlspecialchars($randaWallet['message'] ?? 'Unable to fetch balance') ?>
                <?php if (!empty($randaWallet['http_code'])): ?>
                    (HTTP <?= (int)$randaWallet['http_code'] ?>)
                <?php endif; ?>
            </small>
        <?php endif; ?>
    </div>

    <a href="?refresh_wallet=1" class="btn btn-light btn-sm fw-bold">
        <i class="fas fa-sync-alt"></i>&nbsp; Refresh Balance
    </a>
</div>
<!-- ──────────────────────────────────────────────────────────────── -->

                    
                    <!-- Charts -->
                    <div class="row mt-4">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h6>Verification Distribution</h6>
                                </div>
                                <div class="card-body">
                                    <canvas id="verificationChart" height="250"></canvas>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h6>Recent Transactions</h6>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr><th>User</th><th>Amount</th><th>Status</th><th>Date</th></tr>
                                            </thead>
                                            <tbody>
                                                <?php while($trans = $recent_transactions->fetch_assoc()): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($trans['full_name'] ?? $trans['org_name']); ?></td>
                                                    <td>₦<?php echo number_format($trans['amount'], 2); ?></td>
                                                    <td><span class="badge bg-<?php echo $trans['status'] == 'success' ? 'success' : ($trans['status'] == 'pending' ? 'warning' : 'danger'); ?>"><?php echo $trans['status']; ?></span></td>
                                                    <td><?php echo date('M d, H:i', strtotime($trans['created_at'])); ?></td>
                                                </tr>
                                                <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Users -->
                    <div class="card mt-4">
                        <div class="card-header">
                            <h6>Recent Registered Users</h6>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr><th>Name/Organization</th><th>Email</th><th>Phone</th><th>Type</th><th>Registered</th><th>Action</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php while($user = $recent_users->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($user['full_name'] ?? $user['org_name']); ?></td>
                                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                                            <td><?php echo htmlspecialchars($user['phone']); ?></td>
                                            <td><span class="badge bg-info"><?php echo $user['account_type']; ?></span></td>
                                            <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                            <td><a href="user-details.php?id=<?php echo $user['id']; ?>" class="btn btn-sm btn-primary">View</a></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Verification Chart
        const ctx = document.getElementById('verificationChart').getContext('2d');
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['NIN Verifications', 'Phone Verifications', 'Demographic Verifications'],
                datasets: [{
                    data: [<?php echo $verifications['nin'] ?? 0; ?>, <?php echo $verifications['phone'] ?? 0; ?>, <?php echo $verifications['demo'] ?? 0; ?>],
                    backgroundColor: ['#667eea', '#764ba2', '#f093fb']
                }]
            }
        });
    </script>
</body>
</html>
