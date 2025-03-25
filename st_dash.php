<?php session_start(); include 'db_connect.php'; 

// Check if the student is logged in
if (!isset($_SESSION['student_id'])) {
    header('Location: login.php');
    exit();
}

$student_id = $_SESSION['student_id']; // Assuming student_id is stored in session after login

// Process reservation form submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['resource_id'])) {
    $resource_id = $_POST['resource_id'];
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    
    // Validate inputs
    if (empty($resource_id) || empty($start_time) || empty($end_time)) {
        $reservation_error = "All fields are required";
    } elseif ($start_time >= $end_time) {
        $reservation_error = "End time must be after start time";
    } else {
        // Insert the reservation into the database
        $insert_query = "INSERT INTO reservation_requests (student_id, resource_id, start_time, end_time, status) 
                         VALUES (?, ?, ?, ?, 'pending')";
        $stmt = $conn->prepare($insert_query);
        $stmt->bind_param("iiss", $student_id, $resource_id, $start_time, $end_time);
        
        if ($stmt->execute()) {
            $reservation_success = "Reservation request submitted successfully!";
        } else {
            $reservation_error = "Error submitting reservation: " . $conn->error;
        }
    }
}

// Fetch student details including registered course
$student_query = "SELECT id, first_name, last_name, email, registered_course, batch_id, birth_date, gender, username FROM student WHERE id = ?";
$stmt = $conn->prepare($student_query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student_result = $stmt->get_result();
$student = $student_result->fetch_assoc();

// Ensure the registered_course exists and is correct
$registered_course = $student['registered_course']; // Get the registered course
if (empty($registered_course)) {
    echo json_encode(['error' => 'No registered course found for this student.']);
    exit();
}

// Log the registered_course value for debugging
error_log("Registered course ID: " . $registered_course);

$class_schedule_query = "
    SELECT 
        c.id AS class_id,
        c.course_id AS class_course_id,
        c.schedule_date,
        c.start_time,
        c.end_time
    FROM class_schedules c
    WHERE c.course_id = ? ";
 
$stmt = $conn->prepare($class_schedule_query);
$stmt->bind_param("i", $registered_course);
$stmt->execute();
$class_result = $stmt->get_result();

// Check if any class schedules are found
if ($class_result->num_rows === 0) {
    echo json_encode(['error' => 'No class schedules found for this course.']);
    exit();
}

$class_schedules = [];
while ($row = $class_result->fetch_assoc()) {
    // Add class schedules to the array
    $class_schedules[] = [
        'id' => 'class_' . $row['class_id'],
        'title' => 'Class for Course ' . $row['class_course_id'],
        'start' => $row['schedule_date'] . 'T' . $row['start_time'], // Ensure ISO format for FullCalendar
        'end' => $row['schedule_date'] . 'T' . $row['end_time'], // Ensure ISO format for FullCalendar
        'backgroundColor' => '#007bff', // Blue for class schedules
        'borderColor' => '#007bff',
        'className' => 'event-type-class',
        'description' => 'Class Schedule: Course ' . $row['class_course_id']
    ];
}
$unread_count = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(*) AS unread_count 
    FROM chat_messages 
    WHERE student_id = '{$_SESSION['student_id']}' AND sender_type = 'lecturer' AND is_read = 0
"))['unread_count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@3.10.2/dist/fullcalendar.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.1/moment.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@3.10.2/dist/fullcalendar.min.js"></script>
    <link rel="stylesheet" href="styles.css">
    <style>
        /* Custom styles for the dashboard */
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f8f9fa;
        }
        
        .button-container {
            margin: 20px 0;
        }
        
        .button-container button {
            padding: 10px 20px;
            margin-right: 10px;
            margin-bottom: 10px;
            background-color: #0F0E47;
            color: white;
            border: none;
            cursor: pointer;
            border-radius: 4px;
            width: 100%;
        }
        
        .button-container button:hover {
            background-color: #2980b9;
        }
        
        /* Calendar */
        #calendar {
            width: 100%;
            height: auto;
            margin: 0 auto;
        }
        
        /* Increase the height of calendar cells */
        .fc-day {
            height: 80px !important;
        }
        
        /* Make events more visible */
        .fc-event {
            padding: 6px 8px !important;
            font-size: 14px !important;
            border-radius: 4px !important;
            margin-bottom: 3px !important;
            cursor: pointer !important;
            font-weight: bold !important;
        }
        
        /* Main Layout */
        .main-container {
            display: flex;
            flex-direction: column;
            padding: 20px;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        @media (min-width: 992px) {
            .main-container {
                flex-direction: row;
                justify-content: space-between;
            }
        }
        
        /* Sidebar and Calendar */
        .sidebar-container {
            width: 100%;
            padding: 20px;
            background: #f4f4f4;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        
        @media (min-width: 992px) {
            .sidebar-container {
                width: 20%;
                margin-bottom: 0;
                margin-right: 20px;
            }
        }
        
        .calendar-container {
            width: 100%;
            padding: 20px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }
        
        @media (min-width: 992px) {
            .calendar-container {
                width: 75%;
            }
        }
        
        /* Popup styles */
        .popup {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.3);
            z-index: 1000;
            max-width: 500px;
            width: 90%;
        }
        
        .popup h2 {
            margin-top: 0;
            color: #2c3e50;
            border-bottom: 1px solid #eee;
            padding-bottom: 10px;
        }
        
        .popup button {
            padding: 10px 20px;
            background-color: #3498db;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            margin-top: 15px;
            font-weight: bold;
        }
        
        .popup button:hover {
            background-color: #2980b9;
        }
        
        /* Event type indicators */
        .event-indicator {
            display: inline-block;
            width: 15px;
            height: 15px;
            margin-right: 8px;
            border-radius: 50%;
        }
        
        .event-type-event {
            background-color: #FF5733;
        }
        
        .event-type-class {
            background-color: #3498DB;
        }
        
        .event-legend {
            margin-top: 20px;
            padding: 15px;
            background: #f9f9f9;
            border-radius: 5px;
            display: flex;
            justify-content: center;
        }
        
        .legend-item {
            margin: 0 15px;
            display: flex;
            align-items: center;
            font-weight: bold;
        }
        
        /* Header styling */
        h2 {
            color: #2c3e50;
        }
        
        /* Event details styling */
        #eventDetails {
            line-height: 1.6;
            font-size: 16px;
        }
        
        /* Hide the header right buttons (day, week, month) */
        .fc-right {
            display: none !important;
        }
        
        /* Make today's date more visible */
        .fc-today {
            background-color: #f0f8ff !important;
        }
        
        /* Make month title larger */
        .fc-center h2 {
            font-size: 24px !important;
        }
        
        /* Resource Reservation Form */
        .reservation-form {
            margin-top: 20px;
            padding: 20px;
            background: #e9ecef;
            border-radius: 10px;
        }
        
        .reservation-form input,
        .reservation-form select,
        .reservation-form button {
            padding: 10px;
            margin: 10px 0;
            width: 100%;
            border-radius: 4px;
            border: 1px solid #ccc;
        }
        
        .reservation-form button {
            background-color: #0F0E47;
            color: white;
            cursor: pointer;
        }
        
        .reservation-form button:hover {
            background-color: #0F0E47;
        }
        
        /* Reservation messages */
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 4px;
        }
        
        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }
        
        .alert-danger {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }
        
        /* Reservation table */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        table th, table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        table th {
            background-color: #f2f2f2;
            font-weight: bold;
        }
        
        table tr:hover {
            background-color: #f5f5f5;
        }

        
/* Header */
header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #0F0E47;
    padding: 15px 30px;
    box-shadow: 0px 4px 8px rgba(255, 255, 255, 0.1);
    position: sticky;
    top: 0;
    z-index: 999;
}

.header-left {
    display: flex;
    align-items: center;
}

.logo {
    width: 55px;
    margin-right: 15px;
    transition: transform 0.3s ease-in-out;
}

.logo:hover {
    transform: scale(1.1);
}

header .text h1 {
    font-size: 22px;
    color: white;
    margin: 0;
}

header .text p {
    font-size: 14px;
    color: #8686AC;
    margin: 0;
}

nav ul {
    list-style: none;
    display: flex;
}

nav ul li {
    margin-left: 25px;
}

nav ul li a {
    color: white;
    text-decoration: none;
    font-size: 16px;
    padding: 10px 15px;
    border-radius: 5px;
    transition: background 0.3s ease-in-out;
}

nav ul li a:hover {
    background: #505081;
}

    </style>


</head>
<body>
   <!-- Header -->
<header>
    <div class="header-left">
        <img src="images/logo2.png" alt="Smart Campus Logo" class="logo">
        <div class="text">
            <h1>Smart Campus</h1>
            <p>Management System</p>
        </div>
    </div>
    <nav>
        <ul>
            <li><a href="login.php">⬅ Back</a></li>
            <li><a href="index.php">Logout</a></li>
            <li><a href="#" id="themeToggle">☀🌙</a></li>
        </ul>
    </nav>
</header>

<!-- Main Layout -->
<div class="main-container">
    <!-- Sidebar (Left Side) -->
    <div class="sidebar-container">
        <h2>Welcome, <?php echo $student['first_name']; ?>!</h2>
        
        <!-- Section Buttons -->
        <div class="button-container">
            <button onclick="location.href='st_view_profile.php'">View Profile</button>
            <button onclick="location.href='view_files.php'">View Files</button>
                
            <div class="dashboard-section" onclick="window.location='messages.php';" style="cursor: pointer;">
    <h3>📥Messages</h3>
    <button class="button-container">View Messages</button>
   </div>
    <div> <button onclick="location.href='view_mail.php'">View Mail</button></div>
        <?php if ($unread_count > 0): ?>
        <span class="badge" style="background-color: red; color: white; padding: 5px 10px; border-radius: 10px; font-weight: bold;">
            <?= $unread_count ?> New
        </span>
    <?php endif; ?> </div>
                
        <!-- Display reservation messages -->
        <?php if (isset($reservation_success)): ?>
            <div class="alert alert-success"><?php echo $reservation_success; ?></div>
        <?php endif; ?>
        
        <?php if (isset($reservation_error)): ?>
            <div class="alert alert-danger"><?php echo $reservation_error; ?></div>
        <?php endif; ?>
                
        <!-- Reservation Form -->
        <div class="reservation-form">
            <h3>Reserve a Resource</h3>
            <form method="POST" action="">
                <label for="resource_id">Resource</label>
                <select name="resource_id" id="resource_id" required>
                    <option value="">Select Resource</option>
                    <?php
                    // Fetch available resources
                    $resources_query = "SELECT id, resource_name FROM resources WHERE status = 'available'";
                    $resources_result = $conn->query($resources_query);
                    while ($resource = $resources_result->fetch_assoc()) {
                        echo "<option value='{$resource['id']}'>{$resource['resource_name']}</option>";
                    }
                    ?>
                </select>
                
                <label for="start_time">Start Time</label>
                <input type="datetime-local" id="start_time" name="start_time" required>
                
                <label for="end_time">End Time</label>
                <input type="datetime-local" id="end_time" name="end_time" required>
                
                <button type="submit">Submit Reservation</button>
            </form>
        </div>
    </div>
    <!-- Display Student's Reservation Status -->
    <div style="text-align: center;">
  <h3>Your Reservation Status</h3>
</div>

<div style="margin-left:-150px" >
<table>
    <br><br><br><br><br>
    <thead>
        <tr>
            <th>Resource</th>
            <th>Start Time</th>
            <th>End Time</th>
            <th>Status</th> 
        </tr>
    </thead>
    <tbody>

        <?php
        // Fetch all reservations made by the student
        $reservation_query = "SELECT r.resource_name, rr.start_time, rr.end_time, rr.status
                              FROM reservation_requests rr
                              JOIN resources r ON rr.resource_id = r.id
                              WHERE rr.student_id = ?";
        $stmt = $conn->prepare($reservation_query);
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            echo "<tr>
                    <td>" . $row['resource_name'] . "</td>
                    <td>" . $row['start_time'] . "</td>
                    <td>" . $row['end_time'] . "</td>
                    <td>" . ucfirst($row['status']) . "</td>
                </tr>";
        }
        ?>
    </tbody>
    
</table>

</div>

    <!-- Calendar (Right Side) -->
    <div class="calendar-container">
        <h2>Event Calendar</h2>
        <div id="calendar"></div>

        <!-- Legend for event types -->
        <div class="event-legend">
            <div class="legend-item">
                <span class="event-indicator event-type-event"></span> Events
            </div>
            <div class="legend-item">
                <span class="event-indicator event-type-class"></span> Class Schedules
            </div>
        </div>
    </div>
</div>

<!-- Event Details Pop-up -->
<div id="eventPopup" class="popup" style="display:none;">
    <h2 id="popupTitle">Event Details</h2>
    <div id="eventDetails"></div>
    <button onclick="closePopup()">Close</button>
</div>

<script>
$(document).ready(function() {
    // Fetch class schedules and events (already filtered by PHP)
    $.ajax({
        url: 'fetch_calendar_student_data.php',  // PHP script to fetch class schedules and events
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            console.log("Fetched data: ", data);  // Log the fetched data to check the structure

            // Format the class schedules for FullCalendar
            var formattedClassSchedules = data.class_schedules.map(function(event) {
                return {
                    id: event.id,
                    title: event.title, // Ensure we only keep the title
                    start: event.start,
                    end: event.end,
                    backgroundColor: event.backgroundColor,
                    borderColor: event.borderColor,
                    description: event.description,
                    className: event.className
                };
            });

            console.log("Formatted class schedules: ", formattedClassSchedules);  // Log formatted class schedules for debugging

            // Format the events for FullCalendar
            var formattedEvents = data.events.map(function(event) {
                return {
                    id: event.id,
                    title: event.title, // Ensure we only keep the title
                    start: event.start,
                    end: event.end,
                    backgroundColor: event.backgroundColor,
                    borderColor: event.borderColor,
                    description: event.description,
                    className: event.className
                };
            });

            console.log("Formatted events: ", formattedEvents);  // Log formatted events for debugging

            // Combine class schedules and events into one array
            var combinedEvents = formattedClassSchedules.concat(formattedEvents);  // Combine both arrays

            // Initialize FullCalendar with class schedules and events
            $('#calendar').fullCalendar({
                events: combinedEvents,  // Combine class schedules and events
                header: {
                    left: 'prev,next today',
                    center: 'title',
                    right: '' // Removed day, week, month buttons
                },
                defaultView: 'month',
                height: 650,
                aspectRatio: 1.35,
                contentHeight: 600,
                eventLimit: true,
                eventLimitText: 'more',

                // Customize event rendering to display only titles and hide times
                eventRender: function(event, element) {
                    // Set the event's title to be displayed in the calendar, remove time
                    element.find('.fc-title').text(event.title);  // Only show the title, not the time
                    element.find('.fc-time').remove();  // Remove time from the event box
                },

                eventClick: function(calEvent, jsEvent, view) {
                    // Set popup content with better formatting and additional information
                    var detailsHtml = 
                        "<strong>Title:</strong> " + calEvent.title + "<br>" +
                        "<strong>Date:</strong> " + moment(calEvent.start).format('YYYY-MM-DD') + "<br>" +
                        "<strong>Time:</strong> " + moment(calEvent.start).format('HH:mm') + " - " + moment(calEvent.end).format('HH:mm') + "<br>" +
                        "<strong>Description:</strong><br>" + 
                        (calEvent.description ? calEvent.description : 'No description available'); 

                    // Update the pop-up content
                    document.getElementById("eventDetails").innerHTML = detailsHtml;
                    document.getElementById("eventPopup").style.display = "block";
                }
            });
        },
        error: function(xhr, status, error) {
            console.error("Error fetching class schedules:", error);
            alert('Error loading calendar data. Please try again later.');
        }
    });
});

// Close the pop-up when the user clicks the "close" button
function closePopup() {
    document.getElementById("eventPopup").style.display = "none";
}

</script>

</body>
</html>