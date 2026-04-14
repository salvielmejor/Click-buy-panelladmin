<?php
// ── DB Connection ────────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_USER', 'tienda_user');
define('DB_PASS', '123');
define('DB_NAME', 'tienda_base_dades');

session_start();

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Error de conexión: " . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

// ── Auth ─────────────────────────────────────────────────────────────
$error = '';
if (!isset($_SESSION['admin'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
        $email = $conn->real_escape_string($_POST['email']);
        $pass  = $conn->real_escape_string($_POST['password']);
        $res   = $conn->query("SELECT * FROM users WHERE email='$email' AND password_hash='$pass' AND name='admin'");
        if ($res && $res->num_rows > 0) {
            $_SESSION['admin'] = true;
            $_SESSION['admin_name'] = $res->fetch_assoc()['name'];
        } else {
            $error = 'Credenciales incorrectas o no tienes permisos de admin.';
        }
    }
    if (!isset($_SESSION['admin'])) {
        // Show login page
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin — Iniciar Sesión</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
<style>
<?php include 'css/style.css'; ?>
body { display: flex; align-items: center; justify-content: center; min-height: 100vh; }
</style>
</head>
<body>
<div class="login-wrap" style="width:100%">
  <span class="logo" style="display:block;text-align:center;margin-bottom:2rem">⚙️ Admin Panel</span>
  <div class="login-box">
    <h2>Acceso Administrador</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="post">
      <div class="form-group">
        <label>Email</label>
        <input type="email" name="email" required placeholder="admin@tienda.com">
      </div>
      <div class="form-group">
        <label>Contraseña</label>
        <input type="password" name="password" required placeholder="••••••••">
      </div>
      <button type="submit" name="login" class="btn btn-primary" style="width:100%;padding:.75rem">Entrar</button>
    </form>
  </div>
</div>
</body>
</html>
        <?php
        $conn->close(); exit;
    }
}

// ── Logout ───────────────────────────────────────────────────────────
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin.php');
    exit;
}

// ── CRUD Actions ─────────────────────────────────────────────────────
$msg = '';

// DELETE product
if (isset($_GET['delete_product'])) {
    $id = (int)$_GET['delete_product'];
    $conn->query("UPDATE products SET active=0 WHERE id=$id");
    $msg = 'Producto desactivado correctamente.';
}
// REACTIVATE product
if (isset($_GET['activate_product'])) {
    $id = (int)$_GET['activate_product'];
    $conn->query("UPDATE products SET active=1 WHERE id=$id");
    $msg = 'Producto reactivado correctamente.';
}
// SAVE product (add/edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_product'])) {
    $pid   = (int)$_POST['product_id'];
    $name  = $conn->real_escape_string($_POST['name']);
    $desc  = $conn->real_escape_string($_POST['description']);
    $price = (float)$_POST['price'];
    $stock = (int)$_POST['stock'];
    $image = $conn->real_escape_string($_POST['image']);
    if ($pid > 0) {
        $conn->query("UPDATE products SET name='$name', description='$desc', price=$price, stock=$stock, image='$image' WHERE id=$pid");
        $msg = 'Producto actualizado correctamente.';
    } else {
        $conn->query("INSERT INTO products (name, description, price, stock, image, active) VALUES ('$name','$desc',$price,$stock,'$image',1)");
        $msg = 'Producto creado correctamente.';
    }
}
// DELETE user
if (isset($_GET['delete_user'])) {
    $id = (int)$_GET['delete_user'];
    if ($id !== 1) { // Never delete admin
        $conn->query("DELETE FROM users WHERE id=$id");
        $msg = 'Usuario eliminado correctamente.';
    }
}
// UPDATE order status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order'])) {
    $oid    = (int)$_POST['order_id'];
    $status = $conn->real_escape_string($_POST['status']);
    $conn->query("UPDATE orders SET status='$status' WHERE id=$oid");
    $msg = 'Estado del pedido actualizado.';
}

// ── Active tab ───────────────────────────────────────────────────────
$tab = $_GET['tab'] ?? 'dashboard';

// ── Data Queries ─────────────────────────────────────────────────────
// Dashboard stats
$total_orders   = $conn->query("SELECT COUNT(*) c FROM orders")->fetch_assoc()['c'];
$total_revenue  = $conn->query("SELECT SUM(total_amount) s FROM orders")->fetch_assoc()['s'] ?? 0;
$total_products = $conn->query("SELECT COUNT(*) c FROM products WHERE active=1")->fetch_assoc()['c'];
$total_users    = $conn->query("SELECT COUNT(*) c FROM users WHERE name != 'admin'")->fetch_assoc()['c'];
$low_stock      = $conn->query("SELECT COUNT(*) c FROM products WHERE stock=0 AND active=1")->fetch_assoc()['c'];

// Recent orders
$recent_orders = $conn->query("SELECT o.*, u.name as username FROM orders o JOIN users u ON o.user_id=u.id ORDER BY o.created_at DESC LIMIT 8");

// Best selling products
$best_sellers = $conn->query("SELECT p.name, SUM(oi.quantity) as total_sold, SUM(oi.line_total) as revenue FROM order_items oi JOIN products p ON oi.product_id=p.id GROUP BY oi.product_id ORDER BY total_sold DESC LIMIT 5");

// All products
$products = $conn->query("SELECT * FROM products ORDER BY active DESC, id ASC");

// All users
$users = $conn->query("SELECT * FROM users ORDER BY id ASC");

// All orders with items count
$orders = $conn->query("SELECT o.*, u.name as username, COUNT(oi.id) as items_count FROM orders o JOIN users u ON o.user_id=u.id LEFT JOIN order_items oi ON o.id=oi.order_id GROUP BY o.id ORDER BY o.created_at DESC");

// All order items grouped by order (for expandable rows)
$order_items_map = [];
$oi_res = $conn->query("SELECT oi.order_id, p.name as product_name, p.image, oi.quantity, oi.unit_price, oi.line_total FROM order_items oi JOIN products p ON oi.product_id=p.id ORDER BY oi.order_id");
if ($oi_res) {
    while ($row = $oi_res->fetch_assoc()) {
        $order_items_map[$row['order_id']][] = $row;
    }
}

// Product detail view
$view_product = null;
if (isset($_GET['view_product'])) {
    $vpid = (int)$_GET['view_product'];
    $res  = $conn->query("SELECT p.*, COALESCE(SUM(oi.quantity),0) as total_sold, COALESCE(SUM(oi.line_total),0) as total_revenue, COUNT(DISTINCT oi.order_id) as order_count FROM products p LEFT JOIN order_items oi ON p.id=oi.product_id WHERE p.id=$vpid GROUP BY p.id");
    if ($res) $view_product = $res->fetch_assoc();
}

// Product for editing
$edit_product = null;
if (isset($_GET['edit_product'])) {
    $eid = (int)$_GET['edit_product'];
    $res = $conn->query("SELECT * FROM products WHERE id=$eid");
    if ($res) $edit_product = $res->fetch_assoc();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Panel de Administración</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
<style>
<?php
$css = file_get_contents(__DIR__ . '/css/style.css');
echo $css;
?>

/* ── Admin Layout ────────────────────────────────── */
.admin-wrap { display: flex; min-height: 100vh; }

.sidebar {
  width: 240px;
  background: var(--ink);
  color: #fff;
  display: flex;
  flex-direction: column;
  padding: 0;
  position: sticky;
  top: 0;
  height: 100vh;
  flex-shrink: 0;
}

.sidebar-logo {
  font-family: 'DM Serif Display', serif;
  font-size: 1.3rem;
  color: var(--accent);
  padding: 1.5rem 1.5rem 1rem;
  border-bottom: 1px solid rgba(255,255,255,.08);
  display: flex;
  align-items: center;
  gap: .5rem;
}

.sidebar-label {
  font-size: .68rem;
  font-weight: 600;
  letter-spacing: .1em;
  text-transform: uppercase;
  color: rgba(255,255,255,.3);
  padding: 1.2rem 1.5rem .4rem;
}

.sidebar nav {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 0 .75rem;
  flex: 1;
}

.sidebar nav a {
  display: flex;
  align-items: center;
  gap: .65rem;
  padding: .65rem .75rem;
  border-radius: 8px;
  font-size: .88rem;
  font-weight: 500;
  color: rgba(255,255,255,.55);
  transition: all .18s;
}
.sidebar nav a:hover { color: #fff; background: rgba(255,255,255,.07); }
.sidebar nav a.active { color: #fff; background: var(--accent); }

.sidebar-footer {
  padding: 1rem .75rem 1.25rem;
  border-top: 1px solid rgba(255,255,255,.08);
}
.sidebar-footer a {
  display: flex;
  align-items: center;
  gap: .5rem;
  color: rgba(255,255,255,.45);
  font-size: .82rem;
  padding: .5rem .75rem;
  border-radius: 8px;
  transition: all .2s;
}
.sidebar-footer a:hover { color: #fff; background: rgba(220,38,38,.3); }

.admin-main { flex: 1; display: flex; flex-direction: column; overflow: hidden; }

.admin-header {
  background: var(--surface);
  border-bottom: 1px solid var(--border);
  padding: 0 2rem;
  height: 60px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-shrink: 0;
  position: sticky;
  top: 0;
  z-index: 50;
}

.admin-header h1 {
  font-family: 'DM Serif Display', serif;
  font-size: 1.25rem;
  color: var(--ink);
}

.admin-content { padding: 2rem; flex: 1; overflow-y: auto; }

/* ── Stat Cards ──────────────────────────────────── */
.stat-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 1.25rem; margin-bottom: 2rem; }

.stat-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1.25rem 1.5rem;
  display: flex;
  flex-direction: column;
  gap: .3rem;
  transition: box-shadow .2s, transform .2s;
}
.stat-card:hover { box-shadow: var(--shadow); transform: translateY(-2px); }

.stat-label { font-size: .78rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .07em; }
.stat-value { font-family: 'DM Serif Display', serif; font-size: 2rem; color: var(--ink); line-height: 1; }
.stat-sub { font-size: .78rem; color: var(--muted); }
.stat-card.accent-card { background: var(--accent); border-color: var(--accent); }
.stat-card.accent-card .stat-label,
.stat-card.accent-card .stat-value,
.stat-card.accent-card .stat-sub { color: #fff; }
.stat-card.warn-card { background: #FEF3C7; border-color: #FCD34D; }
.stat-card.warn-card .stat-value { color: #92400E; }

/* ── Sections ────────────────────────────────────── */
.section-title {
  font-family: 'DM Serif Display', serif;
  font-size: 1.4rem;
  margin-bottom: 1.25rem;
  color: var(--ink);
  display: flex;
  align-items: center;
  gap: .6rem;
}

.panel {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  overflow: hidden;
  box-shadow: var(--shadow);
  margin-bottom: 2rem;
}

.panel-header {
  padding: 1rem 1.5rem;
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: #FAFAF9;
}
.panel-header h3 { font-weight: 600; font-size: .95rem; }

/* ── Table ───────────────────────────────────────── */
.admin-table { width: 100%; border-collapse: collapse; font-size: .88rem; }
.admin-table th {
  background: var(--ink);
  color: #fff;
  padding: .75rem 1rem;
  text-align: left;
  font-size: .78rem;
  font-weight: 600;
  letter-spacing: .05em;
  text-transform: uppercase;
}
.admin-table td {
  padding: .8rem 1rem;
  border-bottom: 1px solid var(--border);
  vertical-align: middle;
}
.admin-table tr:last-child td { border-bottom: none; }
.admin-table tr:hover td { background: #FAFAF9; }

/* ── Status Badges ───────────────────────────────── */
.badge-status {
  display: inline-block;
  padding: .2rem .7rem;
  border-radius: 99px;
  font-size: .75rem;
  font-weight: 600;
}
.badge-completed { background: #D1FAE5; color: #065F46; }
.badge-pending   { background: #FEF3C7; color: #92400E; }
.badge-cancelled { background: #FEE2E2; color: #991B1B; }
.badge-active    { background: #DBEAFE; color: #1E40AF; }
.badge-inactive  { background: #F3F4F6; color: #6B7280; }

/* ── Alert msg ───────────────────────────────────── */
.msg-bar {
  background: #D1FAE5;
  color: #065F46;
  border: 1px solid #6EE7B7;
  border-radius: var(--radius);
  padding: .75rem 1.25rem;
  font-size: .9rem;
  margin-bottom: 1.5rem;
  display: flex;
  align-items: center;
  gap: .5rem;
}

/* ── Form panel ──────────────────────────────────── */
.form-panel {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1.75rem;
  margin-bottom: 2rem;
  box-shadow: var(--shadow);
}
.form-panel h3 {
  font-family: 'DM Serif Display', serif;
  font-size: 1.2rem;
  margin-bottom: 1.25rem;
}
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
@media(max-width:600px) { .form-row { grid-template-columns: 1fr; } }

/* ── Dashboard 2-col ─────────────────────────────── */
.dash-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
@media(max-width:900px) { .dash-grid { grid-template-columns: 1fr; } }

/* ── Action buttons ──────────────────────────────── */
.action-btns { display: flex; gap: .4rem; }
.btn-xs { padding: .3rem .65rem; font-size: .78rem; border-radius: 6px; }

/* ── Stock indicator ─────────────────────────────── */
.stock-bar-wrap { background: var(--border); border-radius: 99px; height: 6px; width: 80px; overflow: hidden; display: inline-block; vertical-align: middle; }
.stock-bar { height: 100%; border-radius: 99px; background: var(--accent2); }
.stock-bar.low { background: #DC2626; }
.stock-bar.zero { background: #9CA3AF; }

/* ── Expandable order rows ───────────────────────── */
.order-row { cursor: pointer; user-select: none; }
.order-row:hover td { background: #F5F2ED !important; }
.order-expand-row { display: none; }
.order-expand-row.open { display: table-row; }
.order-expand-inner {
  padding: 1rem 1.5rem 1.25rem;
  background: #FAFAF9;
  border-bottom: 2px solid var(--accent);
}
.order-expand-inner table { width: 100%; border-collapse: collapse; font-size: .85rem; }
.order-expand-inner table th {
  background: transparent;
  color: var(--muted);
  font-size: .72rem;
  font-weight: 600;
  letter-spacing: .07em;
  text-transform: uppercase;
  padding: .4rem .75rem;
  text-align: left;
  border-bottom: 1px solid var(--border);
}
.order-expand-inner table td {
  padding: .6rem .75rem;
  border-bottom: 1px solid var(--border);
  vertical-align: middle;
  color: var(--ink);
}
.order-expand-inner table tr:last-child td { border-bottom: none; }
.order-expand-inner .item-thumb { width: 36px; height: 36px; object-fit: cover; border-radius: 5px; background: #eee; }
.expand-toggle {
  display: inline-flex; align-items: center; justify-content: center;
  width: 20px; height: 20px; border-radius: 50%;
  background: var(--border); font-size: .7rem;
  transition: transform .2s, background .2s;
  flex-shrink: 0; margin-right: .4rem;
}
.order-row.open .expand-toggle { transform: rotate(180deg); background: var(--accent); color: #fff; }
.order-expand-hint { font-size: .75rem; color: var(--muted); font-style: italic; }

/* ── Product detail view ─────────────────────────── */
.product-detail-grid {
  display: grid; grid-template-columns: 260px 1fr;
  gap: 2rem; align-items: start; margin-bottom: 2rem;
}
@media(max-width:700px) { .product-detail-grid { grid-template-columns: 1fr; } }
.product-detail-img {
  border-radius: var(--radius); overflow: hidden;
  background: #F0EDE8; aspect-ratio: 1;
  display: flex; align-items: center; justify-content: center;
}
.product-detail-img img { width: 100%; height: 100%; object-fit: cover; }
.detail-stat-row { display: grid; grid-template-columns: repeat(3,1fr); gap: 1rem; margin: 1.25rem 0; }
.detail-stat {
  background: var(--bg); border: 1px solid var(--border);
  border-radius: var(--radius); padding: .9rem 1rem; text-align: center;
}
.detail-stat .val { font-family: 'DM Serif Display', serif; font-size: 1.6rem; color: var(--ink); }
.detail-stat .lbl { font-size: .72rem; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: .06em; margin-top: .15rem; }
</style>
</head>
<body>
<div class="admin-wrap">

  <!-- ── Sidebar ── -->
  <aside class="sidebar">
    <div class="sidebar-logo">
      ⚙️ Admin Panel
    </div>

    <span class="sidebar-label">Principal</span>
    <nav>
      <a href="?tab=dashboard" class="<?= $tab==='dashboard'?'active':'' ?>">
        📊 Dashboard
      </a>

      <span class="sidebar-label" style="padding-left:0;margin-top:.5rem">Catálogo</span>
      <a href="?tab=products" class="<?= $tab==='products'?'active':'' ?>">
        📦 Productos
      </a>
      <a href="?tab=add_product" class="<?= $tab==='add_product'||isset($edit_product)?'active':'' ?>">
        ➕ Añadir Producto
      </a>

      <span class="sidebar-label" style="padding-left:0;margin-top:.5rem">Ventas</span>
      <a href="?tab=orders" class="<?= $tab==='orders'?'active':'' ?>">
        🛒 Pedidos
      </a>

      <span class="sidebar-label" style="padding-left:0;margin-top:.5rem">Usuarios</span>
      <a href="?tab=users" class="<?= $tab==='users'?'active':'' ?>">
        👥 Usuarios
      </a>
    </nav>

    <div class="sidebar-footer">
      <a href="index.php" target="_blank">🏪 Ver tienda</a>
      <a href="?logout=1">🚪 Cerrar sesión</a>
    </div>
  </aside>

  <!-- ── Main ── -->
  <div class="admin-main">
    <div class="admin-header">
      <h1>
        <?php
        $titles = ['dashboard'=>'Dashboard','products'=>'Productos','add_product'=>'Añadir Producto','orders'=>'Pedidos','users'=>'Usuarios'];
        if (isset($edit_product)) echo 'Editar Producto: '.htmlspecialchars($edit_product['name']);
        else echo $titles[$tab] ?? 'Admin';
        ?>
      </h1>
      <div style="display:flex;align-items:center;gap:.75rem;font-size:.88rem;color:var(--muted)">
        👤 <?= htmlspecialchars($_SESSION['admin_name'] ?? 'admin') ?>
      </div>
    </div>

    <div class="admin-content">

      <?php if ($msg): ?>
        <div class="msg-bar">✅ <?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>

      <!-- ══════════════ DASHBOARD ══════════════ -->
      <?php if ($tab === 'dashboard'): ?>

        <div class="stat-grid">
          <div class="stat-card accent-card">
            <span class="stat-label">Ingresos Totales</span>
            <span class="stat-value"><?= number_format($total_revenue, 2) ?>€</span>
            <span class="stat-sub">Todos los pedidos</span>
          </div>
          <div class="stat-card">
            <span class="stat-label">Pedidos</span>
            <span class="stat-value"><?= $total_orders ?></span>
            <span class="stat-sub">Total procesados</span>
          </div>
          <div class="stat-card">
            <span class="stat-label">Productos activos</span>
            <span class="stat-value"><?= $total_products ?></span>
            <span class="stat-sub">En catálogo</span>
          </div>
          <div class="stat-card">
            <span class="stat-label">Clientes</span>
            <span class="stat-value"><?= $total_users ?></span>
            <span class="stat-sub">Registrados</span>
          </div>
          <?php if ($low_stock > 0): ?>
          <div class="stat-card warn-card">
            <span class="stat-label">⚠️ Sin stock</span>
            <span class="stat-value"><?= $low_stock ?></span>
            <span class="stat-sub">Productos agotados</span>
          </div>
          <?php endif; ?>
        </div>

        <div class="dash-grid">

          <!-- Recent Orders -->
          <div class="panel">
            <div class="panel-header">
              <h3>🛒 Últimos pedidos</h3>
              <a href="?tab=orders" class="btn btn-outline btn-xs">Ver todos</a>
            </div>
            <table class="admin-table">
              <thead>
                <tr><th>#</th><th>Cliente</th><th>Total</th><th>Estado</th><th>Fecha</th></tr>
              </thead>
              <tbody>
                <?php while ($o = $recent_orders->fetch_assoc()): ?>
                <tr>
                  <td><strong>#<?= $o['id'] ?></strong></td>
                  <td><?= htmlspecialchars($o['username']) ?></td>
                  <td style="color:var(--accent);font-weight:600"><?= number_format($o['total_amount'],2) ?>€</td>
                  <td><span class="badge-status badge-<?= $o['status'] ?>"><?= ucfirst($o['status']) ?></span></td>
                  <td><?= date('d/m/y H:i', strtotime($o['created_at'])) ?></td>
                </tr>
                <?php endwhile; ?>
              </tbody>
            </table>
          </div>

          <!-- Best sellers -->
          <div class="panel">
            <div class="panel-header">
              <h3>🏆 Más vendidos</h3>
            </div>
            <table class="admin-table">
              <thead>
                <tr><th>Producto</th><th>Uds.</th><th>Ingresos</th></tr>
              </thead>
              <tbody>
                <?php while ($bs = $best_sellers->fetch_assoc()): ?>
                <tr>
                  <td><?= htmlspecialchars($bs['name']) ?></td>
                  <td><strong><?= $bs['total_sold'] ?></strong></td>
                  <td style="color:var(--accent)"><?= number_format($bs['revenue'],2) ?>€</td>
                </tr>
                <?php endwhile; ?>
              </tbody>
            </table>
          </div>

        </div>

      <!-- ══════════════ PRODUCTS ══════════════ -->
      <?php elseif ($tab === 'products'): ?>

        <?php if ($view_product): ?>
        <!-- Product detail view -->
        <a href="?tab=products" class="back-link">← Volver al catálogo</a>
        <div class="form-panel" style="margin-bottom:2rem">
          <div class="product-detail-grid">
            <div>
              <div class="product-detail-img">
                <img src="<?= htmlspecialchars($view_product['image']) ?>" alt="<?= htmlspecialchars($view_product['name']) ?>">
              </div>
            </div>
            <div>
              <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:.5rem">
                <h2 style="font-family:'DM Serif Display',serif;font-size:1.8rem"><?= htmlspecialchars($view_product['name']) ?></h2>
                <span class="badge-status <?= $view_product['active'] ? 'badge-active' : 'badge-inactive' ?>">
                  <?= $view_product['active'] ? 'Activo' : 'Inactivo' ?>
                </span>
              </div>
              <p style="color:var(--muted);margin-bottom:1rem;line-height:1.65"><?= htmlspecialchars($view_product['description']) ?></p>
              <div style="font-family:'DM Serif Display',serif;font-size:2rem;color:var(--accent);margin-bottom:.5rem">
                <?= number_format($view_product['price'],2) ?>€
              </div>
              <p style="font-size:.82rem;color:var(--muted);margin-bottom:1.25rem">
                Ruta imagen: <code style="background:var(--bg);padding:.1rem .4rem;border-radius:4px"><?= htmlspecialchars($view_product['image']) ?></code>
              </p>

              <div class="detail-stat-row">
                <div class="detail-stat">
                  <div class="val"><?= $view_product['stock'] ?></div>
                  <div class="lbl">Stock actual</div>
                </div>
                <div class="detail-stat">
                  <div class="val"><?= (int)$view_product['total_sold'] ?></div>
                  <div class="lbl">Unidades vendidas</div>
                </div>
                <div class="detail-stat">
                  <div class="val"><?= number_format($view_product['total_revenue'],0) ?>€</div>
                  <div class="lbl">Ingresos totales</div>
                </div>
              </div>

              <div style="display:flex;gap:.75rem;margin-top:.5rem">
                <a href="?tab=add_product&edit_product=<?= $view_product['id'] ?>" class="btn btn-secondary">✏️ Editar producto</a>
                <?php if ($view_product['active']): ?>
                  <a href="?delete_product=<?= $view_product['id'] ?>&tab=products" class="btn btn-danger" onclick="return confirm('¿Desactivar este producto?')">🗑️ Desactivar</a>
                <?php else: ?>
                  <a href="?activate_product=<?= $view_product['id'] ?>&tab=products" class="btn btn-outline">♻️ Reactivar</a>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <?php
        // Orders that contain this product
        $prod_orders = $conn->query("SELECT o.id, o.created_at, o.status, u.name as username, oi.quantity, oi.unit_price, oi.line_total FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN users u ON o.user_id=u.id WHERE oi.product_id={$view_product['id']} ORDER BY o.created_at DESC");
        ?>
        <div class="panel">
          <div class="panel-header"><h3>🛒 Pedidos que contienen este producto</h3></div>
          <table class="admin-table">
            <thead>
              <tr><th>Pedido</th><th>Cliente</th><th>Cantidad</th><th>Precio ud.</th><th>Subtotal línea</th><th>Estado</th><th>Fecha</th></tr>
            </thead>
            <tbody>
              <?php if ($prod_orders && $prod_orders->num_rows > 0):
                while ($po = $prod_orders->fetch_assoc()): ?>
              <tr>
                <td><strong>#<?= $po['id'] ?></strong></td>
                <td><?= htmlspecialchars($po['username']) ?></td>
                <td><strong><?= $po['quantity'] ?></strong></td>
                <td><?= number_format($po['unit_price'],2) ?>€</td>
                <td style="color:var(--accent);font-weight:600"><?= number_format($po['line_total'],2) ?>€</td>
                <td><span class="badge-status badge-<?= $po['status'] ?>"><?= ucfirst($po['status']) ?></span></td>
                <td><?= date('d/m/y H:i', strtotime($po['created_at'])) ?></td>
              </tr>
              <?php endwhile; else: ?>
              <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:2rem">Ningún pedido contiene este producto.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <?php else: // Normal products list ?>

        <div style="display:flex;justify-content:flex-end;margin-bottom:1.25rem">
          <a href="?tab=add_product" class="btn btn-primary">➕ Nuevo producto</a>
        </div>

        <div class="panel">
          <table class="admin-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Imagen</th>
                <th>Nombre</th>
                <th>Precio</th>
                <th>Stock</th>
                <th>Estado</th>
                <th>Acciones</th>
              </tr>
            </thead>
            <tbody>
              <?php while ($p = $products->fetch_assoc()): ?>
              <tr>
                <td><?= $p['id'] ?></td>
                <td>
                  <img src="<?= htmlspecialchars($p['image']) ?>" alt="" style="width:45px;height:45px;object-fit:cover;border-radius:6px;background:#eee">
                </td>
                <td><strong><?= htmlspecialchars($p['name']) ?></strong></td>
                <td style="color:var(--accent);font-weight:600"><?= number_format($p['price'],2) ?>€</td>
                <td>
                  <?php
                  $pct = min(100, ($p['stock']/100)*100);
                  $cls = $p['stock'] == 0 ? 'zero' : ($p['stock'] < 10 ? 'low' : '');
                  ?>
                  <div style="display:flex;align-items:center;gap:.5rem">
                    <span><?= $p['stock'] ?></span>
                    <div class="stock-bar-wrap">
                      <div class="stock-bar <?= $cls ?>" style="width:<?= min(100,$p['stock']) ?>%"></div>
                    </div>
                  </div>
                </td>
                <td>
                  <span class="badge-status <?= $p['active'] ? 'badge-active' : 'badge-inactive' ?>">
                    <?= $p['active'] ? 'Activo' : 'Inactivo' ?>
                  </span>
                </td>
                <td>
                  <div class="action-btns">
                    <a href="?tab=products&view_product=<?= $p['id'] ?>" class="btn btn-outline btn-xs">🔍 Ver</a>
                    <a href="?tab=add_product&edit_product=<?= $p['id'] ?>" class="btn btn-secondary btn-xs">✏️ Editar</a>
                    <?php if ($p['active']): ?>
                      <a href="?delete_product=<?= $p['id'] ?>&tab=products" class="btn btn-danger btn-xs" onclick="return confirm('¿Desactivar este producto?')">🗑️</a>
                    <?php else: ?>
                      <a href="?activate_product=<?= $p['id'] ?>&tab=products" class="btn btn-outline btn-xs">♻️</a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        </div>

        <?php endif; // end view_product else ?>

      <!-- ══════════════ ADD / EDIT PRODUCT ══════════════ -->
      <?php elseif ($tab === 'add_product' || isset($edit_product)): ?>

        <div class="form-panel">
          <h3><?= $edit_product ? '✏️ Editar Producto' : '➕ Nuevo Producto' ?></h3>
          <form method="post">
            <input type="hidden" name="product_id" value="<?= $edit_product['id'] ?? 0 ?>">
            <div class="form-row">
              <div class="form-group">
                <label>Nombre</label>
                <input type="text" name="name" required value="<?= htmlspecialchars($edit_product['name'] ?? '') ?>">
              </div>
              <div class="form-group">
                <label>Precio (€)</label>
                <input type="number" name="price" step="0.01" required value="<?= $edit_product['price'] ?? '' ?>">
              </div>
            </div>
            <div class="form-group">
              <label>Descripción</label>
              <input type="text" name="description" required value="<?= htmlspecialchars($edit_product['description'] ?? '') ?>">
            </div>
            <div class="form-row">
              <div class="form-group">
                <label>Stock</label>
                <input type="number" name="stock" required value="<?= $edit_product['stock'] ?? 0 ?>">
              </div>
              <div class="form-group">
                <label>Ruta imagen (ej: img/producto.jpg)</label>
                <input type="text" name="image" value="<?= htmlspecialchars($edit_product['image'] ?? '') ?>">
              </div>
            </div>
            <?php if ($edit_product && $edit_product['image']): ?>
            <div style="margin-bottom:1rem">
              <img src="<?= htmlspecialchars($edit_product['image']) ?>" alt="" style="height:80px;border-radius:8px;background:#eee;object-fit:cover">
            </div>
            <?php endif; ?>
            <div style="display:flex;gap:.75rem">
              <button type="submit" name="save_product" class="btn btn-primary">
                <?= $edit_product ? '💾 Guardar cambios' : '➕ Crear producto' ?>
              </button>
              <a href="?tab=products" class="btn btn-outline">Cancelar</a>
            </div>
          </form>
        </div>

      <!-- ══════════════ ORDERS ══════════════ -->
      <?php elseif ($tab === 'orders'): ?>

        <p class="order-expand-hint" style="margin-bottom:1rem;color:var(--muted);font-size:.85rem">
          💡 Haz clic en cualquier fila para ver los artículos del pedido.
        </p>

        <div class="panel">
          <table class="admin-table">
            <thead>
              <tr>
                <th></th>
                <th>#</th>
                <th>Cliente</th>
                <th>Artículos</th>
                <th>Subtotal</th>
                <th>Envío</th>
                <th>Total</th>
                <th>Estado</th>
                <th>Fecha</th>
                <th>Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php while ($o = $orders->fetch_assoc()):
                $oid = $o['id'];
                $items = $order_items_map[$oid] ?? [];
              ?>
              <tr class="order-row" onclick="toggleOrder(<?= $oid ?>)" id="row-<?= $oid ?>">
                <td style="width:32px">
                  <span class="expand-toggle">▼</span>
                </td>
                <td><strong>#<?= $oid ?></strong></td>
                <td><?= htmlspecialchars($o['username']) ?></td>
                <td>
                  <span style="font-weight:600"><?= $o['items_count'] ?></span>
                  <span style="color:var(--muted);font-size:.8rem"> art.</span>
                </td>
                <td><?= number_format($o['subtotal'],2) ?>€</td>
                <td><?= $o['shipping_cost'] > 0 ? number_format($o['shipping_cost'],2).'€' : '<span style="color:var(--muted)">Gratis</span>' ?></td>
                <td style="color:var(--accent);font-weight:700"><?= number_format($o['total_amount'],2) ?>€</td>
                <td>
                  <span class="badge-status badge-<?= $o['status'] ?>"><?= ucfirst($o['status']) ?></span>
                </td>
                <td><?= date('d/m/y H:i', strtotime($o['created_at'])) ?></td>
                <td onclick="event.stopPropagation()">
                  <form method="post" style="display:flex;gap:.4rem;align-items:center">
                    <input type="hidden" name="order_id" value="<?= $oid ?>">
                    <select name="status" style="padding:.3rem .5rem;border:1.5px solid var(--border);border-radius:6px;font-size:.8rem;font-family:inherit">
                      <option value="pending"   <?= $o['status']==='pending'  ?'selected':'' ?>>Pending</option>
                      <option value="completed" <?= $o['status']==='completed'?'selected':'' ?>>Completed</option>
                      <option value="cancelled" <?= $o['status']==='cancelled'?'selected':'' ?>>Cancelled</option>
                    </select>
                    <button type="submit" name="update_order" class="btn btn-secondary btn-xs">✔</button>
                  </form>
                </td>
              </tr>
              <tr class="order-expand-row" id="expand-<?= $oid ?>">
                <td colspan="10" style="padding:0">
                  <div class="order-expand-inner">
                    <?php if (empty($items)): ?>
                      <p style="color:var(--muted);font-size:.85rem;padding:.5rem 0">Sin artículos registrados.</p>
                    <?php else: ?>
                    <table>
                      <thead>
                        <tr>
                          <th style="width:50px">Img</th>
                          <th>Producto</th>
                          <th>Precio ud.</th>
                          <th>Cantidad</th>
                          <th>Total línea</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($items as $it): ?>
                        <tr>
                          <td>
                            <img class="item-thumb" src="<?= htmlspecialchars($it['image']) ?>" alt="">
                          </td>
                          <td><strong><?= htmlspecialchars($it['product_name']) ?></strong></td>
                          <td><?= number_format($it['unit_price'],2) ?>€</td>
                          <td>
                            <span style="background:var(--ink);color:#fff;border-radius:99px;padding:.15rem .6rem;font-size:.82rem;font-weight:600">
                              × <?= $it['quantity'] ?>
                            </span>
                          </td>
                          <td style="color:var(--accent);font-weight:700"><?= number_format($it['line_total'],2) ?>€</td>
                        </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                    <?php endif; ?>
                    <div style="text-align:right;margin-top:.75rem;padding-top:.75rem;border-top:1px solid var(--border)">
                      <span style="font-size:.82rem;color:var(--muted)">Envío: <?= $o['shipping_cost'] > 0 ? number_format($o['shipping_cost'],2).'€' : 'Gratis' ?></span>
                      &nbsp;·&nbsp;
                      <span style="font-family:'DM Serif Display',serif;font-size:1.1rem">
                        Total: <strong style="color:var(--accent)"><?= number_format($o['total_amount'],2) ?>€</strong>
                      </span>
                    </div>
                  </div>
                </td>
              </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        </div>

        <script>
        function toggleOrder(id) {
          var row    = document.getElementById('row-' + id);
          var expand = document.getElementById('expand-' + id);
          var isOpen = expand.classList.contains('open');
          // Close all
          document.querySelectorAll('.order-expand-row.open').forEach(function(el){ el.classList.remove('open'); });
          document.querySelectorAll('.order-row.open').forEach(function(el){ el.classList.remove('open'); });
          // Open clicked (if it was closed)
          if (!isOpen) {
            expand.classList.add('open');
            row.classList.add('open');
          }
        }
        </script>

      <!-- ══════════════ USERS ══════════════ -->
      <?php elseif ($tab === 'users'): ?>

        <div class="panel">
          <table class="admin-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Nombre</th>
                <th>Email</th>
                <th>Teléfono</th>
                <th>Saldo</th>
                <th>Tarjeta</th>
                <th>Registro</th>
                <th>Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php while ($u = $users->fetch_assoc()): ?>
              <tr>
                <td><?= $u['id'] ?></td>
                <td>
                  <strong><?= htmlspecialchars($u['name']) ?></strong>
                  <?php if ($u['name'] === 'admin'): ?>
                    <span class="badge-status badge-active" style="margin-left:.3rem">Admin</span>
                  <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td><?= htmlspecialchars($u['phone'] ?: '—') ?></td>
                <td style="font-weight:600;color:var(--accent2)"><?= number_format($u['saldo'],2) ?>€</td>
                <td>
                  <?php if ($u['credit_card']): ?>
                    <span style="font-family:monospace;font-size:.82rem">
                      ••••&nbsp;<?= substr($u['credit_card'],-4) ?>
                    </span>
                    <?php if ($u['card_exp']): ?>
                      <span style="font-size:.75rem;color:var(--muted)"><?= htmlspecialchars($u['card_exp']) ?></span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span style="color:var(--muted)">—</span>
                  <?php endif; ?>
                </td>
                <td><?= date('d/m/y', strtotime($u['created_at'])) ?></td>
                <td>
                  <?php if ($u['name'] !== 'admin'): ?>
                    <a href="?delete_user=<?= $u['id'] ?>&tab=users" class="btn btn-danger btn-xs" onclick="return confirm('¿Eliminar este usuario? Esta acción no se puede deshacer.')">🗑️ Eliminar</a>
                  <?php else: ?>
                    <span style="color:var(--muted);font-size:.8rem">—</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        </div>

      <?php endif; ?>

    </div><!-- /admin-content -->
  </div><!-- /admin-main -->

</div><!-- /admin-wrap -->

</body>
</html>
<?php $conn->close(); ?>
