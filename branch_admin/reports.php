<?php
// This page provides the user interface for selecting reports.
// It directs all requests to the 'generate_report.php' and other report generation scripts.
include 'header.php';
include 'sidebar.php';

?>

<!-- Font Awesome CDN link to ensure icons are visible -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">

<!-- Custom Styles for the Reports Center -->
<style>
    .report-card {
        transition: all 0.3s ease-in-out;
        border: 1px solid #e3e6f0;
        min-height: 160px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .report-card .card-body {
        position: relative;
        padding: 18px;
    }

    .report-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .15) !important;
        border-color: #007bff;
    }

    .report-card .card-header {
        font-weight: 600;
    }

    .report-card .card-body .icon {
        font-size: 3rem;
        color: #dddfeb;
        position: absolute;
        right: 15px;
        top: 15px;
        transition: all 0.3s ease;
    }

    .report-card:hover .card-body .icon {
        color: #c5c9d6;
        transform: scale(1.1);
    }

    .quick-report-btn {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border: none;
        color: white;
        padding: 10px 20px;
        border-radius: 25px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .quick-report-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        color: white;
    }

    .alert-quick-access {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border: none;
        color: white;
        border-radius: 15px;
    }

    /* Responsive tweaks: increase readability on small screens */
    @media (max-width: 992px) {
        .report-card {
            min-height: 150px;
        }

        .report-card .card-body .icon {
            font-size: 2.6rem;
            right: 12px;
            top: 12px;
        }

        .quick-report-btn {
            padding: 8px 14px;
            font-size: 0.9rem;
            border-radius: 20px;
        }
    }

    @media (max-width: 576px) {
        .report-card {
            min-height: 140px;
        }

        .report-card .card-body .icon {
            font-size: 2.2rem;
            right: 10px;
            top: 10px;
            opacity: 0.85;
        }

        .report-card .card-body p {
            font-size: 0.95rem;
        }

        .alert-quick-access {
            padding: 12px;
        }
    }

    /* Tooltips helper style for info icons */
    .help-icon {
        color: #6c757d;
        margin-left: 6px;
        cursor: pointer;
    }

    .small-label {
        font-size: 0.85rem;
        color: #6c757d;
    }

    .member-reports-controls {
        display: flex;
        gap: 10px;
        align-items: center;
        margin-bottom: 10px;
    }

    /* ensure forms stack nicely on small screens */
    .quick-access-forms form {
        display: inline-block;
        margin-left: 6px;
        margin-right: 6px;
    }
</style>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-chart-pie"></i> Reports Center</h1>
                    <p class="text-muted">Generate and download detailed PDF reports for your branch.</p>
                </div>
                <div class="col-sm-6">
                    <div class="float-right">
                        <small class="text-muted">Last updated: <?php echo date('d M Y, H:i'); ?></small>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">

            <!-- Quick Access Section -->
            <div class="alert alert-quick-access mb-4">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h5 class="mb-1"><i class="fas fa-bolt mr-2"></i>Quick Generate Reports</h5>
                        <p class="mb-0">Generate commonly used reports with pre-filled today's date for quick access.</p>
                    </div>
                    <div class="col-md-4 text-right quick-access-forms">
                        <!-- Ordering updated: Attendance quick-generate first, then Today's Earnings -->
                        <form action="generate_report.php" method="POST" target="_blank" class="d-inline mr-2" title="Quickly generate this month's member attendance PDF" data-toggle="tooltip" data-placement="bottom">
                            <input type="hidden" name="report_type" value="member_attendance">
                            <input type="hidden" name="month" value="<?php echo date('Y-m'); ?>">
                            <button type="submit" class="btn quick-report-btn btn-sm" aria-label="This Month's Attendance">
                                <i class="fas fa-users mr-1"></i> This Month's Attendance
                            </button>
                        </form>

                        <form action="generate_report.php" method="POST" target="_blank" class="d-inline" title="Quickly generate today's earnings summary" data-toggle="tooltip" data-placement="bottom">
                            <input type="hidden" name="report_type" value="branch_earnings">
                            <input type="hidden" name="start_date" value="<?php echo date('Y-m-d'); ?>">
                            <input type="hidden" name="end_date" value="<?php echo date('Y-m-d'); ?>">
                            <button type="submit" class="btn quick-report-btn btn-sm" aria-label="Today's Earnings">
                                <i class="fas fa-calendar-day mr-1"></i> Today's Earnings
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Financial Reports Section -->
            <h4 class="mb-3 mt-4"><i class="fas fa-dollar-sign text-primary mr-2"></i> Financial Reports</h4>
            <div class="row">
                <div class="col-lg-6 mb-4">
                    <div class="card report-card h-100">
                        <div class="card-header bg-primary text-white">
                            <h3 class="card-title"><i class="fas fa-chart-line mr-2"></i>Branch Earnings Report
                                <i class="fas fa-info-circle help-icon" data-toggle="tooltip" data-placement="top" title="Calculates revenue from registrations, renewals and payments in the selected date range."></i>
                            </h3>
                        </div>
                        <div class="card-body position-relative">
                            <i class="fas fa-chart-line icon"></i>
                            <p>Calculates total income from new member fees and renewals within a selected date range.</p>
                            <form action="generate_report.php" method="POST" target="_blank">
                                <input type="hidden" name="report_type" value="branch_earnings">
                                <div class="row">
                                    <div class="col-sm-6 form-group">
                                        <label>Start Date:</label>
                                        <input type="date" name="start_date" class="form-control" value="<?php echo date('Y-m-01'); ?>" required>
                                    </div>
                                    <div class="col-sm-6 form-group">
                                        <label>End Date:</label>
                                        <input type="date" name="end_date" class="form-control" value="<?php echo date('Y-m-t'); ?>" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary" title="Generate Branch Earnings PDF"><i class="fas fa-file-pdf mr-1"></i> Generate PDF</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6 mb-4">
                    <div class="card report-card h-100">
                        <div class="card-header bg-info text-white">
                            <h3 class="card-title"><i class="fas fa-file-invoice-dollar mr-2"></i>Expense Report
                                <i class="fas fa-info-circle help-icon" data-toggle="tooltip" data-placement="top" title="Select date range to fetch expenses for the branch."></i>
                            </h3>
                        </div>
                        <div class="card-body position-relative">
                            <i class="fas fa-file-invoice-dollar icon"></i>
                            <p>Provides a detailed list of all branch expenses within a specified date range.</p>
                            <form action="generate_expense_report.php" method="POST" target="_blank">
                                <div class="row">
                                    <div class="col-sm-6 form-group">
                                        <label>Start Date:</label>
                                        <input type="date" name="start_date" class="form-control" value="<?php echo date('Y-m-01'); ?>" required>
                                    </div>
                                    <div class="col-sm-6 form-group">
                                        <label>End Date:</label>
                                        <input type="date" name="end_date" class="form-control" value="<?php echo date('Y-m-t'); ?>" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-info" title="Generate Expense Report PDF"><i class="fas fa-file-pdf mr-1"></i> Generate PDF</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Member Reports Section (Due Members can be placed first/last via control) -->
            <h4 class="mb-3 mt-4"><i class="fas fa-users text-success mr-2"></i> Member Reports</h4>

            <!-- Controls for Member Reports -->
            <div class="member-reports-controls">
                <div class="small-label">Place Due Members card:</div>
                <select id="due-position" class="form-select form-select-sm" style="width:140px;">
                    <option value="first">First</option>
                    <option value="last" selected>Last</option>
                </select>
                <i class="fas fa-info-circle help-icon" data-toggle="tooltip" data-placement="top" title="Choose whether the Due Members card appears first or last in this block. Your choice is remembered in this browser."></i>
            </div>

            <div class="row member-reports-row">
                <!-- Due Members Report (moved into DOM but will be reordered by JS based on selection;
                     we give it an id so script can move it) -->
                <div class="col-lg-4 mb-4" id="due-card-wrap">
                    <div class="card report-card h-100">
                        <div class="card-header bg-danger text-white">
                            <h3 class="card-title"><i class="fas fa-money-bill-wave mr-2"></i>Due Members Report
                                <i class="fas fa-info-circle help-icon" data-toggle="tooltip" data-placement="top" title="List of members with outstanding dues, sorted by priority."></i>
                            </h3>
                        </div>
                        <div class="card-body position-relative">
                            <i class="fas fa-money-bill-wave icon"></i>
                            <p>List of all members with outstanding due payments. Priority-based sorting by overdue days.</p>
                            <form action="generate_report.php" method="POST" target="_blank">
                                <input type="hidden" name="report_type" value="due_report">
                                <button type="submit" class="btn btn-danger" title="Generate Due Members PDF"><i class="fas fa-file-pdf mr-1"></i> Generate Due Report</button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Active Members -->
                <div class="col-lg-4 mb-4">
                    <div class="card report-card h-100">
                        <div class="card-header bg-success text-white">
                            <h3 class="card-title"><i class="fas fa-user-check mr-2"></i>Active Members List
                                <i class="fas fa-info-circle help-icon" data-toggle="tooltip" data-placement="top" title="All members with active subscriptions (not expired)."></i>
                            </h3>
                        </div>
                        <div class="card-body position-relative">
                            <i class="fas fa-user-check icon"></i>
                            <p>A complete list of all members with a current, non-expired subscription.</p>
                            <form action="generate_report.php" method="POST" target="_blank">
                                <input type="hidden" name="report_type" value="active_members">
                                <button type="submit" class="btn btn-success" title="Download Active Members PDF"><i class="fas fa-file-pdf mr-1"></i> Download List</button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Expired Members -->
                <div class="col-lg-4 mb-4">
                    <div class="card report-card h-100">
                        <div class="card-header bg-warning text-dark">
                            <h3 class="card-title"><i class="fas fa-user-times mr-2"></i>Expired Members List
                                <i class="fas fa-info-circle help-icon" data-toggle="tooltip" data-placement="top" title="Members whose plans have expired. Useful for renewal campaigns."></i>
                            </h3>
                        </div>
                        <div class="card-body position-relative">
                            <i class="fas fa-user-times icon"></i>
                            <p>A list of members whose plans have expired. Useful for renewal follow-ups.</p>
                            <form action="generate_report.php" method="POST" target="_blank">
                                <input type="hidden" name="report_type" value="expired_members">
                                <button type="submit" class="btn btn-warning" title="Download Expired Members PDF"><i class="fas fa-file-pdf mr-1"></i> Download List</button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- New Registrations -->
                <div class="col-lg-4 mb-4">
                    <div class="card report-card h-100">
                        <div class="card-header bg-secondary text-white">
                            <h3 class="card-title"><i class="fas fa-user-plus mr-2"></i>New Registrations Report
                                <i class="fas fa-info-circle help-icon" data-toggle="tooltip" data-placement="top" title="Reports new member registrations in the chosen date range."></i>
                            </h3>
                        </div>
                        <div class="card-body position-relative">
                            <i class="fas fa-user-plus icon"></i>
                            <p>Lists all members who registered within a specific date range.</p>
                            <form action="generate_report.php" method="POST" target="_blank">
                                <input type="hidden" name="report_type" value="new_registrations">
                                <div class="row">
                                    <div class="col-sm-6 form-group">
                                        <label>Start Date:</label>
                                        <input type="date" name="start_date" class="form-control" value="<?php echo date('Y-m-01'); ?>" required>
                                    </div>
                                    <div class="col-sm-6 form-group">
                                        <label>End Date:</label>
                                        <input type="date" name="end_date" class="form-control" value="<?php echo date('Y-m-t'); ?>" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-secondary" title="Generate New Registrations PDF"><i class="fas fa-file-pdf mr-1"></i> Generate PDF</button>
                            </form>
                        </div>
                    </div>
                </div>

            </div> <!-- .member-reports-row -->

            <!-- Separate Attendance Section (Members & Staff) -->
            <h4 class="mb-3 mt-4"><i class="fas fa-calendar-check text-primary mr-2"></i> Attendance</h4>
            <div class="row">
                <div class="col-lg-6 mb-4">
                    <div class="card report-card h-100">
                        <div class="card-header bg-primary text-white">
                            <h3 class="card-title"><i class="fas fa-calendar-check mr-2"></i>Member Attendance Report
                                <i class="fas fa-info-circle help-icon" data-toggle="tooltip" data-placement="top" title="Monthly calendar-style attendance for all members."></i>
                            </h3>
                        </div>
                        <div class="card-body position-relative">
                            <i class="fas fa-calendar-check icon"></i>
                            <p>Generates a monthly, calendar-style attendance sheet for all members.</p>
                            <form action="generate_report.php" method="POST" target="_blank">
                                <input type="hidden" name="report_type" value="member_attendance">
                                <div class="form-group">
                                    <label>Select Month:</label>
                                    <input type="month" name="month" class="form-control" value="<?php echo date('Y-m'); ?>" required>
                                </div>
                                <button type="submit" class="btn btn-primary" title="Generate Member Attendance PDF"><i class="fas fa-file-pdf mr-1"></i> Generate PDF</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6 mb-4">
                    <div class="card report-card h-100">
                        <div class="card-header bg-dark text-white">
                            <h3 class="card-title"><i class="fas fa-clipboard-user mr-2"></i>Staff Attendance Report
                                <i class="fas fa-info-circle help-icon" data-toggle="tooltip" data-placement="top" title="Monthly attendance log for staff including lates/absences."></i>
                            </h3>
                        </div>
                        <div class="card-body position-relative">
                            <i class="fas fa-clipboard-user icon"></i>
                            <p>A detailed monthly attendance log for all staff, highlighting lates and absences.</p>
                            <form action="generate_report.php" method="POST" target="_blank">
                                <input type="hidden" name="report_type" value="staff_attendance">
                                <div class="form-group">
                                    <label>Select Month:</label>
                                    <input type="month" name="month" class="form-control" value="<?php echo date('Y-m'); ?>" required>
                                </div>
                                <button type="submit" class="btn btn-dark" title="Generate Staff Attendance PDF"><i class="fas fa-file-pdf mr-1"></i> Generate PDF</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Advanced Reports Section -->
            <h4 class="mb-3 mt-4"><i class="fas fa-cog text-info mr-2"></i> Advanced Reports</h4>
            <div class="row">
                <div class="col-lg-6 mb-4">
                    <div class="card report-card h-100">
                        <div class="card-header bg-info text-white">
                            <h3 class="card-title"><i class="fas fa-calendar-alt mr-2"></i>Monthly Member Attendance (Enhanced)</h3>
                        </div>
                        <div class="card-body position-relative">
                            <i class="fas fa-calendar-alt icon"></i>
                            <p>Comprehensive monthly attendance report with statistics and member photos.</p>
                            <form action="generate_member_report.php" method="GET" target="_blank">
                                <div class="form-group">
                                    <label>Select Month:</label>
                                    <input type="month" name="month" class="form-control" value="<?php echo date('Y-m'); ?>" required>
                                </div>
                                <button type="submit" class="btn btn-info"><i class="fas fa-file-pdf mr-1"></i> Generate Enhanced Report</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6 mb-4">
                    <div class="card report-card h-100">
                        <div class="card-header bg-secondary text-white">
                            <h3 class="card-title"><i class="fas fa-chart-bar mr-2"></i>Custom Date Range Reports</h3>
                        </div>
                        <div class="card-body position-relative">
                            <i class="fas fa-chart-bar icon"></i>
                            <p>Generate custom reports for any date range with multiple metrics.</p>
                            <div class="alert alert-info">
                                <small><i class="fas fa-info-circle mr-1"></i> Use the financial reports section above for custom date ranges.</small>
                            </div>
                            <button type="button" class="btn btn-secondary" onclick="$('html, body').animate({scrollTop: 0}, 500);">
                                <i class="fas fa-arrow-up mr-1"></i> Go to Financial Reports
                            </button>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </section>
</div>

<script>
    $(document).ready(function() {
        // Initialize Bootstrap tooltips (requires Bootstrap JS included globally)
        if (typeof $().tooltip === 'function') {
            $('[data-toggle="tooltip"]').tooltip();
        }

        // Add loading state to report generation buttons
        $('form[target="_blank"]').on('submit', function() {
            var btn = $(this).find('button[type="submit"]');
            var originalText = btn.html();
            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Generating...');

            setTimeout(function() {
                btn.prop('disabled', false).html(originalText);
            }, 3000);
        });

        // Set default dates for forms (keeps previous logic)
        var today = new Date();
        var firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
        var lastDay = new Date(today.getFullYear(), today.getMonth() + 1, 0);

        // Format dates for input fields
        var firstDayStr = firstDay.toISOString().split('T')[0];
        var lastDayStr = lastDay.toISOString().split('T')[0];

        // Auto-fill date ranges where not already set
        $('input[name="start_date"]').each(function() {
            if (!$(this).val()) {
                $(this).val(firstDayStr);
            }
        });

        $('input[name="end_date"]').each(function() {
            if (!$(this).val()) {
                $(this).val(lastDayStr);
            }
        });

        // Member Reports - Due card placement control (first / last)
        var dueSelect = $('#due-position');
        var dueWrap = $('#due-card-wrap');
        var container = $('.member-reports-row');

        // Read saved preference from localStorage if present
        var saved = localStorage.getItem('reports_due_position') || 'last';
        dueSelect.val(saved);

        function placeDueCard(pos) {
            if (pos === 'first') {
                // insert as the first child in the .member-reports-row
                container.prepend(dueWrap);
            } else {
                // append as last child
                container.append(dueWrap);
            }
            // store choice
            localStorage.setItem('reports_due_position', pos);
        }

        // initialize placement
        placeDueCard(dueSelect.val());

        dueSelect.on('change', function() {
            placeDueCard($(this).val());
        });
    });
</script>

<?php
include '../footer.php';
?>