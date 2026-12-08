<?php
session_start();
include "../includes/connections.php";

if (isset($_GET['deleteID'])) {
$id = (int) $_GET['deleteID'];
$from = $_GET['from'] ?? '';
$session_role = $_SESSION['role'] ?? '';
if (empty($_SESSION['logged_in']) || !isManagementRole((string) $session_role)
  || (isReadOnlyRole((string) $session_role)
    && ($from !== 'projects'
      || !canManageProject($con, $id, (string) $session_role, (int) ($_SESSION['user_id'] ?? 0))))) {
  http_response_code(403);
  exit('Forbidden');
}
if(!empty($_GET['urlID'])){
    $url = $_GET['urlID'];
}


if($from == 'category'){

  $sql = "delete from `ticket_category` where category_id =$id";
  $result = mysqli_query($con, $sql);

  header("Location:settings/ticket-category.php");
}

if($from == 'projectComments'){

  if (!isManagementRole($session_role)) {
    http_response_code(403);
    exit('Forbidden');
  }
  $commentProject = mysqli_query($con, "SELECT project_id FROM project_comments WHERE comment_id = $id");
  $comment = $commentProject ? mysqli_fetch_assoc($commentProject) : null;
  if (!$comment || !canEditProject($con, (int) $comment['project_id'], (string) $session_role, (int) $_SESSION['user_id'])) {
    http_response_code(403);
    exit('Forbidden');
  }
  $sql = "delete from `project_comments` where comment_id =$id";
  $result = mysqli_query($con, $sql);
  echo '<script>window.close();</script>';
}


if($from == 'taskComments'){

  if (!isManagementRole($session_role)) {
    http_response_code(403);
    exit('Forbidden');
  }
  $commentProject = mysqli_query($con, "SELECT projects_task.project_id FROM task_comments
    INNER JOIN projects_task ON projects_task.task_id = task_comments.task_id
    WHERE task_comments.comment_id = $id");
  $comment = $commentProject ? mysqli_fetch_assoc($commentProject) : null;
  if (!$comment || !canEditProject($con, (int) $comment['project_id'], (string) $session_role, (int) $_SESSION['user_id'])) {
    http_response_code(403);
    exit('Forbidden');
  }
  $sql = "delete from `task_comments` where comment_id =$id";
  $result = mysqli_query($con, $sql);
  echo '<script>window.close();</script>';
}


if($from == 'files'){

if (!isManagementRole($session_role)) {
  http_response_code(403);
  exit('Forbidden');
}

$project_id = (int) ($_GET['project_id'] ?? 0);
if (!canEditProject($con, $project_id, (string) $session_role, (int) $_SESSION['user_id'])) {
  http_response_code(403);
  exit('Forbidden');
}

  $qpfiles = "SELECT * FROM projects WHERE project_id = $project_id";
$rpfiles = mysqli_query($con, $qpfiles);

if (mysqli_num_rows($rpfiles) > 0) {
  while ($rowpfiles = $rpfiles->fetch_assoc()) {
    $file_list = $rowpfiles['files'];
  }
}
$files = explode(",", $file_list);

$index = array_search($id, $files);

// If the ID is found, remove it from the array
if ($index !== false) {
    unset($files[$index]);
}
$newFiles = implode(",", $files);


$sql = "UPDATE projects SET files = '$newFiles'  WHERE project_id = '$project_id'";
$result = mysqli_query($con, $sql);


  $sql = "delete from `files` where id =$id";
  $result = mysqli_query($con, $sql);
  echo '<script>window.close();</script>';



}






if($from == 'projects'){

  if (!isManagementRole($session_role)) {
    http_response_code(403);
    exit('Forbidden');
  }
  if (!canManageProject($con, $id, (string) $session_role, (int) $_SESSION['user_id'])) {
    http_response_code(403);
    exit('Forbidden');
  }

  $qproject = "Select * from projects where project_id = $id";
  $rproject = mysqli_query($con, $qproject);
  if (mysqli_num_rows($rproject) > 0) {
    while ($rowproject = $rproject->fetch_assoc()) {
      $files = $rowproject['files'];
    }
  }
  
  if(!empty($files)){
  
          $file = explode(',', $files);
          $file_count = count($file);
          for ($j = 0; $j < $file_count; $j++) {
            $project_file = $file[$j];
            $sqlf = "delete from `files` where id =$project_file";
            $resultf = mysqli_query($con, $sqlf);
          }
  }

  mysqli_query($con, "DELETE FROM project_shares WHERE project_id = $id");
  $sql = "delete from `projects` where project_id =$id";
  $result = mysqli_query($con, $sql);

  

  header("Location:projects/list.php");
}



if($from == 'users' || $from == 'technicians' || $from == 'admins' || $from == 'clients'){
  if (!canManageAccounts((string) $session_role)) {
    http_response_code(403);
    exit('Forbidden');
  }

  $sql = "delete from `users_info` where user_id =$id";
  $result = mysqli_query($con, $sql);

  
  $sql = "delete from `users` where user_id =$id";
  $result = mysqli_query($con, $sql);


  if($from == 'users'){
    header("Location:users/list.php");
  }else if($from == 'admins'){
    header("Location:users/admins.php");
  }else if($from == 'technicians'){
    header("Location:users/technicians.php");
  }else if($from == 'clients'){
    header("Location:users/clients.php");
  }
}


if($from == 'comment')
{

    $qcomment = "Select * from ticket_comments where comment_id = $id";
    $rcomment = mysqli_query($con, $qcomment);
    if (mysqli_num_rows($rcomment) > 0) {
      while ($rowcomment = $rcomment->fetch_assoc()) {
        $files = $rowcomment['files'];
        $comment_ticket_id = $rowcomment['ticket_id'];
      }
    }
    
    if(!empty($files)){
    
            $file = explode(',', $files);
            $file_count = count($file);
            for ($j = 0; $j < $file_count; $j++) {
              $comment_file = $file[$j];
              $sqlf = "delete from `files` where id =$comment_file";
              $resultf = mysqli_query($con, $sqlf);
            }
    }

    $last_activity = date("m/d/Y h:i a");
    $sqlup = "update `tickets` set last_activity='$last_activity' where ticket_id='$comment_ticket_id'";
                $updateresult = mysqli_query($con, $sqlup);
    

  $sql = "delete from `ticket_comments` where comment_id =$id";
  $result = mysqli_query($con, $sql);

  header("Location:tickets/view.php?ticketID=$url");
}

if($from == 'tickets'){

    $qticket = "Select * from tickets where ticket_id = $id";
    $rticket = mysqli_query($con, $qticket);
    if (mysqli_num_rows($rticket) > 0) {
      while ($rowticket = $rticket->fetch_assoc()) {
        $files = $rowticket['files'];
      }
    }
    
    if(!empty($files)){
    
            $file = explode(',', $files);
            $file_count = count($file);
            for ($j = 0; $j < $file_count; $j++) {
              $ticket_file = $file[$j];
              $sqlf = "delete from `files` where id =$ticket_file";
              $resultf = mysqli_query($con, $sqlf);
            }
    }


  $sql = "delete from `tickets` where ticket_id =$id";
  $result = mysqli_query($con, $sql);

  header("Location:tickets/list.php");




}



 
}