<?php
function renderPageBreadcrumbs($portal)
{
    $currentPath = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
    $portalRoot = realpath(__DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . $portal);
    if (!$currentPath || !$portalRoot || strpos($currentPath, $portalRoot . DIRECTORY_SEPARATOR) !== 0) {
        return;
    }

    $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', substr($currentPath, strlen($portalRoot) + 1));
    $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $portalUrl = dirname(dirname($scriptPath));
    $portalUrl = $portalUrl === '.' ? '' : rtrim($portalUrl, '/');
    $dashboardUrl = $portalUrl . '/dashboard/dashboard.php';
    $breadcrumbs = [['label' => 'Dashboard', 'href' => $dashboardUrl]];

    if ($relativePath === 'dashboard/dashboard.php' || strpos($relativePath, 'dashboard/dashboard copy') === 0) {
        $breadcrumbs[0]['href'] = null;
    } elseif (strpos($relativePath, 'projects/') === 0) {
        $breadcrumbs[] = ['label' => 'Projects', 'href' => $portalUrl . '/projects/list.php'];
        if (strpos($relativePath, 'projects/view') === 0) {
            $projectId = (int) ($_GET['project'] ?? 0);
            $projectTitle = '';
            if ($projectId > 0) {
                $connectionFile = __DIR__ . DIRECTORY_SEPARATOR . 'connections.php';
                if (!is_file($connectionFile)) {
                    throw new RuntimeException('Unable to load project breadcrumb.');
                }
                require $connectionFile;
                if (!isset($con) || !($con instanceof mysqli)) {
                    throw new RuntimeException('Unable to load project breadcrumb.');
                }
                $projectStmt = mysqli_prepare($con, 'SELECT project_title FROM projects WHERE project_id = ?');
                if (!$projectStmt) {
                    throw new RuntimeException('Unable to load project breadcrumb.');
                }
                mysqli_stmt_bind_param($projectStmt, 'i', $projectId);
                if (!mysqli_stmt_execute($projectStmt)) {
                    mysqli_stmt_close($projectStmt);
                    throw new RuntimeException('Unable to load project breadcrumb.');
                }
                $projectResult = mysqli_stmt_get_result($projectStmt);
                $project = $projectResult ? mysqli_fetch_assoc($projectResult) : null;
                mysqli_stmt_close($projectStmt);
                $projectTitle = trim($project['project_title'] ?? '');
            }
            $projectTitle = $projectTitle ?: 'Project details';
            if (function_exists('mb_substr')) {
                $projectTitle = mb_substr($projectTitle, 0, 100, 'UTF-8');
            } else {
                $projectTitle = substr($projectTitle, 0, 100);
            }
            $breadcrumbs[] = ['label' => $projectTitle, 'href' => null];
        } else {
            $breadcrumbs[count($breadcrumbs) - 1]['href'] = null;
        }
    } elseif (strpos($relativePath, 'tickets/') === 0) {
        $breadcrumbs[] = ['label' => 'Tickets', 'href' => $portalUrl . '/tickets/list.php'];
        if (strpos($relativePath, 'tickets/view') === 0) {
            $ticketId = (int) ($_GET['ticketID'] ?? 0);
            $breadcrumbs[] = ['label' => $ticketId ? 'Ticket #' . $ticketId : 'Ticket details', 'href' => null];
        } else {
            $breadcrumbs[count($breadcrumbs) - 1]['href'] = null;
        }
    } elseif (strpos($relativePath, 'users/') === 0) {
        $userPage = basename($relativePath);
        $usersLabel = match ($userPage) {
            'clients.php' => 'Clerks',
            'technicians.php' => 'Clerks',
            'admins.php' => 'Admins',
            'profile.php' => 'User profile',
            'profile-eval.php' => 'User evaluation',
            default => 'Users',
        };
        $breadcrumbs[] = ['label' => $usersLabel, 'href' => null];
    } elseif (strpos($relativePath, 'settings/') === 0) {
        $breadcrumbs[] = ['label' => 'Settings', 'href' => null];
    } elseif (strpos($relativePath, 'evaluations/') === 0) {
        $breadcrumbs[] = ['label' => 'Evaluations', 'href' => null];
    }

    $items = json_encode($breadcrumbs, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    ?>
    <script>
      (function() {
        var items = <?= $items ?>;
        var insertBreadcrumb = function() {
          var main = document.querySelector('main.content');
          var header = main && main.querySelector('.page-global-header');
          if (main && !main.querySelector('.page-breadcrumb')) {
            header = document.createElement('div');
            header.className = 'page-global-header';
            var nav = document.createElement('nav');
            nav.className = 'page-breadcrumb';
            nav.setAttribute('aria-label', 'Breadcrumb');
            var list = document.createElement('ol');

            items.forEach(function(item, index) {
              var entry = document.createElement('li');
              var isCurrent = index === items.length - 1;
              var label = document.createElement(item.href && !isCurrent ? 'a' : 'span');
              label.textContent = item.label;
              if (item.href && !isCurrent) {
                label.href = item.href;
              } else if (isCurrent) {
                label.setAttribute('aria-current', 'page');
              }
              entry.appendChild(label);

              if (index > 0) {
                var separator = document.createElement('span');
                separator.className = 'breadcrumb-separator';
                separator.setAttribute('aria-hidden', 'true');
                separator.textContent = '/';
                entry.insertBefore(separator, label);
              }
              list.appendChild(entry);
            });

            nav.appendChild(list);
            header.appendChild(nav);
            main.insertBefore(header, main.firstChild);
          }

          var notification = document.createElement('div');
          notification.className = 'dropdown dashboard-notification page-header-notifications';
          notification.id = 'dashboardNotifications';
          notification.dataset.endpoint = '../../includes/dashboard_notifications.php';
          notification.dataset.projectUrl = '../projects/view.php?project=';
          notification.dataset.userId = '<?= (int) ($_SESSION['user_id'] ?? 0) ?>';

          var notificationButton = document.createElement('button');
          notificationButton.className = 'dashboard-notification-button';
          notificationButton.id = 'dashboardNotificationsButton';
          notificationButton.type = 'button';
          notificationButton.setAttribute('data-bs-toggle', 'dropdown');
          notificationButton.setAttribute('aria-expanded', 'false');
          notificationButton.setAttribute('aria-label', 'Notifications');
          var notificationIcon = document.createElement('i');
          notificationIcon.className = 'ri-notification-3-line';
          notificationIcon.setAttribute('aria-hidden', 'true');
          var notificationCount = document.createElement('span');
          notificationCount.className = 'dashboard-notification-count';
          notificationCount.id = 'dashboardNotificationCount';
          notificationCount.hidden = true;
          notificationButton.append(notificationIcon, notificationCount);
          notification.appendChild(notificationButton);

          var menu = document.createElement('div');
          menu.className = 'dropdown-menu dropdown-menu-end dashboard-notification-menu';
          menu.setAttribute('aria-labelledby', 'dashboardNotificationsButton');
          var heading = document.createElement('h2');
          heading.className = 'dashboard-notification-heading';
          heading.textContent = 'Recent activity';
          var activityList = document.createElement('div');
          activityList.className = 'dashboard-notification-list';
          activityList.id = 'dashboardNotificationList';
          activityList.setAttribute('role', 'region');
          activityList.setAttribute('aria-label', 'Recent task and project activity');
          var loading = document.createElement('p');
          loading.className = 'dashboard-notification-empty';
          loading.textContent = 'Loading recent activity...';
          activityList.appendChild(loading);
          menu.append(heading, activityList);
          notification.appendChild(menu);
          if (header) {
            header.appendChild(notification);
          } else {
            notification.hidden = true;
            document.body.appendChild(notification);
          }

          var toast = document.createElement('div');
          toast.className = 'dashboard-notification-toast';
          toast.id = 'dashboardActivityToast';
          toast.setAttribute('role', 'status');
          toast.setAttribute('aria-live', 'polite');
          toast.setAttribute('aria-atomic', 'true');
          toast.hidden = true;
          var toastIcon = document.createElement('i');
          toastIcon.className = 'ri-notification-3-line';
          toastIcon.setAttribute('aria-hidden', 'true');
          var toastCopy = document.createElement('div');
          toastCopy.className = 'dashboard-notification-toast-copy';
          var toastHeading = document.createElement('strong');
          toastHeading.id = 'dashboardActivityToastHeading';
          toastHeading.textContent = 'New activity';
          var toastMessage = document.createElement('span');
          toastMessage.id = 'dashboardActivityToastMessage';
          toastCopy.append(toastHeading, toastMessage);
          var toastDismiss = document.createElement('button');
          toastDismiss.type = 'button';
          toastDismiss.className = 'dashboard-notification-toast-dismiss';
          toastDismiss.id = 'dashboardActivityToastDismiss';
          toastDismiss.setAttribute('aria-label', 'Dismiss notification');
          var dismissIcon = document.createElement('i');
          dismissIcon.className = 'ri-close-line';
          dismissIcon.setAttribute('aria-hidden', 'true');
          toastDismiss.appendChild(dismissIcon);
          toast.append(toastIcon, toastCopy, toastDismiss);
          document.body.appendChild(toast);

          var notificationScript = document.createElement('script');
          notificationScript.src = '../../links/dashboard-notifications.js';
          notificationScript.async = true;
          document.body.appendChild(notificationScript);
        };

        if (document.readyState === 'loading') {
          document.addEventListener('DOMContentLoaded', insertBreadcrumb, { once: true });
        } else {
          insertBreadcrumb();
        }
      })();
    </script>
    <?php
}
