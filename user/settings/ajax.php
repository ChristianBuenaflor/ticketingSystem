<?php
include("../../includes/connections.php");
session_start();

if (empty($_SESSION['logged_in']) || (int) ($_SESSION['user_id'] ?? 0) < 1) {
  http_response_code(401);
  exit('Authentication required.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && (!isset($_POST['csrf_token'], $_SESSION['csrf_token'])
      || !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token']))) {
  http_response_code(403);
  exit('Invalid security token.');
}
$user_id = (int) $_SESSION['user_id'];

$role = normalizeUserRole((string) ($_SESSION['role'] ?? ''));
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && ((!isManagementRole($role)
        && !(isset($_POST['update-my-profile']) && !isset($_POST['post-category']) && $role === 'clerk'))
      || (isReadOnlyRole($role)
        && !(isset($_POST['update-my-profile']) && !isset($_POST['post-category']))))) {
  http_response_code(403);
  exit('Forbidden.');
}



if (isset($_GET['updateid'])) {
  $id = $_GET['updateid'];
  $sql = "SELECT * FROM ticket_category WHERE category_id = $id";
  $result = mysqli_query($con, $sql);
  $row = mysqli_fetch_assoc($result);
  if ($row) {

    $res = [
      'status' => 200,
      'data' => $row,
    ];
    echo json_encode($res);
    return false;
  }
}



if (isset($_POST['post-category'])) {


  $m_categoryId =  mysqli_real_escape_string($con, $_POST['m_categoryId']);

  $category_title =  mysqli_real_escape_string($con, $_POST['category_title']);



  $queryca = "Select * from ticket_category where category = '$category_title'";
  $resultca = mysqli_query($con, $queryca);
  if (mysqli_num_rows($resultca) > 0) {
    $res = [
      'status' => 101,
    ];
    echo json_encode($res);
    return;
  }




  if ($m_categoryId != '') {

    $sqlf = "UPDATE ticket_category SET category='$category_title' WHERE category_id = '$m_categoryId'";
    $resultf = mysqli_query($con, $sqlf);


    if ($resultf) {

      $res = [
        'status' => 200,
        'id' => $m_categoryId,
      ];
      echo json_encode($res);
      return;
    } else {
      echo "error";
    }
  } else {






    date_default_timezone_set('Asia/Manila');



    $query = "INSERT INTO ticket_category (category)
            VALUES ('$category_title')";


    $result = mysqli_query($con, $query);

    if ($result) {
      $last_id = $con->insert_id;

      $res = [
        'status' => 100,
        'id' => sprintf("%04d", $last_id),
      ];
      echo json_encode($res);
      return;
    } else {
      echo "error";
    }
  }











  mysqli_close($con);
}













if (isset($_POST['update-my-profile'])) {


  $first_name = trim((string) ($_POST['first_name'] ?? ''));
  $last_name = trim((string) ($_POST['last_name'] ?? ''));
  if ($first_name === '' || $last_name === '') {
    http_response_code(422);
    echo json_encode(['status' => 105, 'message' => 'First and last name are required.']);
    return;
  }
  $phone = (string) ($_POST['phone'] ?? '');
  $clientele = (string) ($_POST['clientele'] ?? '');
  $skype = (string) ($_POST['skype'] ?? '');
  $job_title = (string) ($_POST['job_title'] ?? '');
  $gender = (string) ($_POST['gender'] ?? '');
  $company_name = (string) ($_POST['company_name'] ?? '');
  $address = (string) ($_POST['address'] ?? '');
  $city = (string) ($_POST['city'] ?? '');
  $state = (string) ($_POST['state'] ?? '');
  $zip = (string) ($_POST['zip'] ?? '');
  $country = (string) ($_POST['country'] ?? '');
  $c_phone = (string) ($_POST['c_phone'] ?? '');
  $website = (string) ($_POST['website'] ?? '');
  $vat_number = (string) ($_POST['vat_number'] ?? '');
  $telegram_1 = (string) ($_POST['telegram_1'] ?? '');
  $telegram_link_1 = (string) ($_POST['telegram_link_1'] ?? '');
  $telegram_2 = (string) ($_POST['telegram_2'] ?? '');
  $telegram_link_2 = (string) ($_POST['telegram_link_2'] ?? '');
  $pinterest = (string) ($_POST['pinterest'] ?? '');
  $instagram = (string) ($_POST['instagram'] ?? '');
  $github = (string) ($_POST['github'] ?? '');
  $tumbir = (string) ($_POST['tumbir'] ?? '');



  $password = (string) ($_POST['password'] ?? '');
  $retype_password = (string) ($_POST['retype_password'] ?? '');
  $passwordChanged = false;


  $email = trim((string) ($_POST['email'] ?? ''));
  $email_verification = (string) ($_POST['email_verification'] ?? '');
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['status' => 151, 'message' => 'Enter a valid email address.']);
    return;
  }




  $image = $_FILES['profile_picture']['tmp_name'] ?? '';
  $imageType = $_FILES['profile_picture']['type'] ?? '';



  $query = "Select * from users where user_id = $user_id";
  $result = mysqli_query($con, $query);
  if (mysqli_num_rows($result) > 0) {
    while ($row = $result->fetch_assoc()) {
      $roles = $row['role'];
      $existing_password = $row['password'];
      $existing_email = $row['email'];
      $verification_code = $row['verification_code'];
    }
  }





  if ($existing_email != $email) {

    if ($email_verification == '') {






      $emailCheck = $con->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ?');
      if (!$emailCheck) {
        http_response_code(500);
        echo json_encode(['message' => 'Unable to verify email address.']);
        return;
      }
      $emailCheck->bind_param('si', $email, $user_id);
      $emailCheck->execute();
      $emailExists = $emailCheck->get_result()->num_rows > 0;
      $emailCheck->close();
      if ($emailExists) {

        $res = [
          'status' => 152,
        ];
        echo json_encode($res);
        return;
      }

      $n = 10;
      function getName($n)
      {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $randomString = '';

        for ($i = 0; $i < $n; $i++) {
          $index = rand(0, strlen($characters) - 1);
          $randomString .= $characters[$index];
        }

        return $randomString;
      }
      $subject = "Verification Code";
      $message = getName($n);
      $new_email = $email;
      if (!include("send.php")) {
        http_response_code(500);
        echo json_encode(['status' => 154, 'message' => 'Unable to send the verification email.']);
        exit;
      }


      $codeStmt = $con->prepare('UPDATE users SET verification_code = ? WHERE user_id = ?');
      if (!$codeStmt) {
        http_response_code(500);
        echo json_encode(['message' => 'Unable to store email verification code.']);
        return;
      }
      $codeStmt->bind_param('si', $message, $user_id);
      if (!$codeStmt->execute()) {
        http_response_code(500);
        echo json_encode(['message' => 'Unable to store email verification code.']);
        $codeStmt->close();
        return;
      }
      $codeStmt->close();

      $res = [
        'status' => 150,
      ];
      echo json_encode($res);
      return;
    } else {
      if ($email_verification != $verification_code) {

        $res = [
          'status' => 153,
        ];
        echo json_encode($res);
        return;
      } else {
        $emailStmt = $con->prepare("UPDATE users SET email = ?, verification_code = '' WHERE user_id = ?");
        if (!$emailStmt) {
          http_response_code(500);
          echo json_encode(['message' => 'Unable to update email address.']);
          return;
        }
        $emailStmt->bind_param('si', $email, $user_id);
        if (!$emailStmt->execute()) {
          http_response_code(500);
          echo json_encode(['message' => 'Unable to update email address.']);
          $emailStmt->close();
          return;
        }
        $emailStmt->close();
      }
    }
  }




  if ($password != '') {


    function validatePassword($password)
    {
      if (strlen($password) < 8) {
        return false;
      }
      if (!preg_match('/[0-9]/', $password)) {
        return false;
      }
      if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) {
        return false;
      }
      if (!preg_match('/[A-Z]/', $password)) {
        return false;
      }
      return true;
    }
    if (validatePassword($password)) {
    } else {
      $res = [
        'status' => 102,
      ];
      echo json_encode($res);
      return;
    }


    if ($retype_password == '') {
      $res = [
        'status' => 103,
      ];
      echo json_encode($res);
      return;
    }

    function validaterePassword($retype_password)
    {
      if (strlen($retype_password) < 8) {
        return false;
      }
      if (!preg_match('/[0-9]/', $retype_password)) {
        return false;
      }
      if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $retype_password)) {
        return false;
      }
      if (!preg_match('/[A-Z]/', $retype_password)) {
        return false;
      }
      return true;
    }
    if (validaterePassword($retype_password)) {
    } else {
      $res = [
        'status' => 102,
      ];
      echo json_encode($res);
      return;
    }



    if ($password == $retype_password) {
      $passwordChanged = true;
    } else {
      $res = [
        'status' => 104,
      ];
      echo json_encode($res);
      return;
    }
  }






  if (!empty($image)) {
    $imageData = file_get_contents($image);

    // Prepare the SQL statement
    $sql = "UPDATE users_info SET profile = ?, profile_type = ? WHERE user_id = ?";
    $stmt = $con->prepare($sql);

    // Bind parameters and execute the statement
    $stmt->bind_param("ssi", $imageData, $imageType, $user_id);
    $stmt->execute();

    // Close the statement
    $stmt->close();
  }



  // general info 
  date_default_timezone_set('Asia/Manila');
  $last_updated = date("m/d/Y h:i a");
  $upQuery = "UPDATE users_info SET last_name = ?, first_name = ?, phone = ?, clientele = ?,
    skype = ?, job_title = ?, gender = ?, company_name = ?, address = ?, city = ?, state = ?,
    zip = ?, country = ?, c_phone = ?, website = ?, vat_number = ?, telegram_1 = ?,
    telegram_link_1 = ?, telegram_2 = ?, telegram_link_2 = ?, pinterest = ?, instagram = ?,
    github = ?, tumbir = ?, last_updated = ? WHERE user_id = ?";
  $profileStmt = $con->prepare($upQuery);
  if (!$profileStmt) {
    http_response_code(500);
    echo json_encode(['message' => 'Unable to prepare profile update.']);
    return;
  }
  $profileStmt->bind_param(
    str_repeat('s', 25) . 'i',
    $last_name,
    $first_name,
    $phone,
    $clientele,
    $skype,
    $job_title,
    $gender,
    $company_name,
    $address,
    $city,
    $state,
    $zip,
    $country,
    $c_phone,
    $website,
    $vat_number,
    $telegram_1,
    $telegram_link_1,
    $telegram_2,
    $telegram_link_2,
    $pinterest,
    $instagram,
    $github,
    $tumbir,
    $last_updated,
    $user_id
  );
  if (!$profileStmt->execute()) {
    http_response_code(500);
    echo json_encode(['message' => 'Unable to save profile information.']);
    $profileStmt->close();
    return;
  }
  $profileStmt->close();

  if ($passwordChanged) {
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $passwordStmt = $con->prepare('UPDATE users SET password = ? WHERE user_id = ?');
    if (!$passwordStmt) {
      http_response_code(500);
      echo json_encode(['message' => 'Unable to update password.']);
      return;
    }
    $passwordStmt->bind_param('si', $hashedPassword, $user_id);
    if (!$passwordStmt->execute()) {
      http_response_code(500);
      echo json_encode(['message' => 'Unable to update password.']);
      $passwordStmt->close();
      return;
    }
    $passwordStmt->close();
    session_destroy();
  }

  $res = [
    'status' => 100,
    'password_changed' => $passwordChanged,
  ];
  echo json_encode($res);
  return;
}
