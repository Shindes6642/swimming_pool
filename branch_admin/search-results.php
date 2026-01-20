<?php
// Include the new header and sidebar
include 'header.php';
include 'sidebar.php';

// -- Initialize Search variables --
$search_query = '';
$results_found = [];

// -- Handle Search Request --
if (isset($_GET['query']) && !empty(trim($_GET['query']))) {
    $search_query = trim($_GET['query']);

    // Prepare a statement to search across multiple fields for the given pool
    $sql = "SELECT id, member_id, name, contact, plan, end_date, status, remaining_fee
            FROM members
            WHERE pool_id = ? AND (name LIKE ? OR contact LIKE ? OR member_id = ?)";

    if ($stmt = $conn->prepare($sql)) {
        $search_param = "%" . $search_query . "%";
        // Note: For member_id, we use the raw query as it's an exact match
        $stmt->bind_param("isss", $pool_id, $search_param, $search_param, $search_query);

        if ($stmt->execute()) {
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $results_found[] = $row;
            }
        } else {
            echo "Error executing search query.";
        }
        $stmt->close();
    }
    $conn->close();
}
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1>Search Results</h1>
                </div>
            </div>
        </div></section>

    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">
                                <?php
                                if (!empty($search_query)) {
                                    echo "Results for: <strong>\"" . htmlspecialchars($search_query) . "\"</strong>";
                                } else {
                                    echo "Please enter a search term.";
                                }
                                ?>
                            </h3>
                        </div>
                        <div class="card-body">
                            <table class="table table-bordered table-striped">
                                <thead>
                                <tr>
                                    <th>Member ID</th>
                                    <th>Name</th>
                                    <th>Contact</th>
                                    <th>Plan</th>
                                    <th>Ends On</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php
                                if (!empty($results_found)) {
                                    foreach ($results_found as $row) {
                                        $status_class = $row['status'] == 'active' ? 'badge-success' : 'badge-danger';
                                        echo "<tr>";
                                        echo "<td>" . htmlspecialchars($row['member_id']) . "</td>";
                                        echo "<td>" . htmlspecialchars($row['name']) . "</td>";
                                        echo "<td>" . htmlspecialchars($row['contact']) . "</td>";
                                        echo "<td>" . htmlspecialchars($row['plan']) . "</td>";
                                        echo "<td>" . date('d-m-Y', strtotime($row['end_date'])) . "</td>";
                                        echo "<td><span class='badge " . $status_class . "'>" . ucfirst($row['status']) . "</span></td>";
                                        echo "<td>
                                                <a href='view-member.php?id=" . $row['id'] . "' class='btn btn-sm btn-info'>View</a>
                                                <a href='edit-member.php?id=" . $row['id'] . "' class='btn btn-sm btn-primary'>Edit</a>
                                              </td>";
                                        echo "</tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='7' class='text-center'>No members found matching your query.</td></tr>";
                                }
                                ?>
                                </tbody>
                            </table>
                        </div>
                        </div>
                    </div>
            </div>
        </div>
    </section>
    </div>
<?php
include '../footer.php';
?>