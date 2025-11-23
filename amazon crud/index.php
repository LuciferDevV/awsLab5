<?php
// ====== CONFIG ======
$MASTER_HOST  = "project-rds-mysql-prod.c1uw2ww2ohtd.eu-central-1.rds.amazonaws.com";
$REPLICA_HOST = "project-rds-mysql-read-replica.c1uw2ww2ohtd.eu-central-1.rds.amazonaws.com";
$DB_USER = "admin";
$DB_PASS = "vladik123";
$DB_NAME = "project_db";

// ====== CONNECTIONS ======
$master = new mysqli($MASTER_HOST, $DB_USER, $DB_PASS, $DB_NAME);
$replica = new mysqli($REPLICA_HOST, $DB_USER, $DB_PASS, $DB_NAME);

if ($master->connect_error)  die("Master connect error: " . $master->connect_error);
if ($replica->connect_error) die("Replica connect error: " . $replica->connect_error);

// ====== CRUD HANDLERS ======
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Create
    if (isset($_POST['create'])) {
        $title = $_POST['title'];
        $category = $_POST['category_id'];
        $master->query("INSERT INTO todos (title, category_id) VALUES ('$title', $category)");
    }

    // Update
    if (isset($_POST['update'])) {
        $id = $_POST['id'];
        $title = $_POST['title'];
        $status = $_POST['status'];
        $master->query("UPDATE todos SET title='$title', status='$status' WHERE id=$id");
    }

    // Delete
    if (isset($_POST['delete'])) {
        $id = $_POST['id'];
        $master->query("DELETE FROM todos WHERE id=$id");
    }

    header("Location: index.php");
    exit;
}

// ====== READ FROM REPLICA ======
$todos = $replica->query("SELECT * FROM todos ORDER BY id DESC");
$categories = $replica->query("SELECT * FROM categories");

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Simple PHP CRUD</title>
    <style>
        body { font-family: Arial; margin: 30px; }
        table { border-collapse: collapse; width: 600px; margin-top:20px; }
        th, td { border: 1px solid #ccc; padding: 8px; }
        input { padding: 5px; }
    </style>
</head>
<body>

<h1>PHP CRUD + Master/Replica (RDS)</h1>

<h2>Create Todo</h2>
<form method="post">
    Title:
    <input type="text" name="title" required>
    Category:
    <select name="category_id">
        <?php while ($cat = $categories->fetch_assoc()): ?>
            <option value="<?= $cat['id'] ?>"><?= $cat['name'] ?></option>
        <?php endwhile; ?>
    </select>
    <button type="submit" name="create">Add</button>
</form>


<h2>Todos (From Read Replica)</h2>
<table>
    <tr>
        <th>ID</th><th>Title</th><th>Status</th><th>Category</th><th>Actions</th>
    </tr>

    <?php while ($t = $todos->fetch_assoc()): ?>
        <tr>
            <td><?= $t['id'] ?></td>
            <td><?= $t['title'] ?></td>
            <td><?= $t['status'] ?></td>
            <td><?= $t['category_id'] ?></td>
            <td>
                <!-- Update form -->
                <form method="post" style="display:inline-block;">
                    <input type="hidden" name="id" value="<?= $t['id'] ?>">
                    <input type="text" name="title" value="<?= $t['title'] ?>" required>
                    <select name="status">
                        <option value="pending"    <?= $t['status']=="pending"?"selected":"" ?>>pending</option>
                        <option value="in_progress"<?= $t['status']=="in_progress"?"selected":"" ?>>in_progress</option>
                        <option value="done"       <?= $t['status']=="done"?"selected":"" ?>>done</option>
                    </select>
                    <button name="update">Update</button>
                </form>

                <!-- Delete form -->
                <form method="post" style="display:inline-block;">
                    <input type="hidden" name="id" value="<?= $t['id'] ?>">
                    <button name="delete" onclick="return confirm('Delete?')">Delete</button>
                </form>
            </td>
        </tr>
    <?php endwhile; ?>
</table>

</body>
</html>
