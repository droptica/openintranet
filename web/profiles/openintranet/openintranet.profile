<?php

/**
 * @file
 * Open Intranet install tasks.
 */

declare(strict_types=1);

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\ChainedFastBackend;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Recipe\Recipe;
use Drupal\Core\Recipe\RecipeRunner;
use Drupal\user\Entity\User;
use Drupal\openintranet\Form\RecipesForm;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\Process\Process;

/**
 * Implements hook_install_tasks().
 */
function openintranet_install_tasks(&$install_state): array {
  // Set a path for private files.
  $settings_path = DRUPAL_ROOT . '/sites/default/settings.php';

  if (is_writable($settings_path)) {
    $contents = file_get_contents($settings_path);

    $contents = str_replace(
      "# \$settings['file_private_path'] = '';",
      "\$settings['file_private_path'] = 'sites/private_files';",
      $contents
    );

    $private_files_dir = DRUPAL_ROOT . '/sites/private_files';
    if (!is_dir($private_files_dir)) {
      mkdir($private_files_dir, 0755, TRUE);
    }

    file_put_contents($settings_path, $contents);
  }
  else {
    error_log('settings.php is not writable.');
  }

  // Check for demo content parameter from drush.
  if (!empty($install_state['forms']['install_configure_form']['enable_demo_content'])) {
    if (!isset($install_state['parameters'])) {
      $install_state['parameters'] = [];
    }
    $install_state['parameters']['recipes'] = ['default_content'];
  }

  // Force content recipe to run if selected.
  $has_content = !empty($install_state['parameters']['recipes']) &&
    in_array('default_content', $install_state['parameters']['recipes']);

  $tasks = [
    'openintranet_apply_core_recipe' => [
      'display_name' => t('Install Open Intranet'),
      'type' => 'batch',
      'run' => INSTALL_TASK_RUN_IF_NOT_COMPLETED,
      'function' => 'openintranet_apply_core_recipe',
    ],
  ];

  // Only show recipes form if demo content not enabled via drush.
  if (empty($install_state['forms']['install_configure_form']['enable_demo_content'])) {
    $tasks['openintranet_choose_recipes'] = [
      'display_name' => t('Choose content'),
      'type' => 'form',
      'run' => INSTALL_TASK_RUN_IF_NOT_COMPLETED,
      'function' => RecipesForm::class,
    ];
  }

  // Add content recipe task if selected.
  if ($has_content) {
    $tasks['openintranet_apply_content_recipe'] = [
      'display_name' => t('Install demo content'),
      'type' => 'batch',
      'run' => INSTALL_TASK_RUN_IF_NOT_COMPLETED,
      'function' => 'openintranet_apply_content_recipe',
    ];
  }

  // The Mercury based theme is installed next to the default theme (recipe
  // openintranet_mercury), after the content recipe placed its blocks.
  $tasks['openintranet_apply_theme_recipe'] = [
    'display_name' => t('Install the Mercury theme'),
    'type' => 'batch',
    'run' => INSTALL_TASK_RUN_IF_NOT_COMPLETED,
    'function' => 'openintranet_apply_theme_recipe',
  ];

  // Canvas last: its file URI override rejects demo file names with spaces.
  $tasks['openintranet_apply_canvas_recipe'] = [
    'display_name' => t('Install Canvas'),
    'type' => 'batch',
    'run' => INSTALL_TASK_RUN_IF_NOT_COMPLETED,
    'function' => 'openintranet_apply_canvas_recipe',
  ];

  $tasks['openintranet_install_finished'] = [
    'display_name' => t('Finishing up'),
    'type' => 'batch',
    'function' => 'openintranet_install_finished',
  ];

  return $tasks;
}

/**
 * Implements hook_install_tasks_alter().
 */
function openintranet_install_tasks_alter(array &$tasks, array $install_state): void {
  // Insert our tasks after the configure form.
  $configure_form_position = array_search('install_configure_form', array_keys($tasks), TRUE);
  if ($configure_form_position !== FALSE) {
    $tasks_before = array_slice($tasks, 0, $configure_form_position + 1, TRUE);
    $tasks_after = array_slice($tasks, $configure_form_position + 1, NULL, TRUE);

    // Get our tasks.
    $our_tasks = openintranet_install_tasks($install_state);

    $tasks = $tasks_before + $our_tasks + $tasks_after;
  }

  // Set the language code to English.
  $GLOBALS['install_state']['parameters'] += ['langcode' => 'en'];
  $tasks['install_select_language']['run'] = INSTALL_TASK_SKIP;
}

/**
 * Applies the core Open Intranet recipe.
 */
function openintranet_apply_core_recipe(array &$install_state): array {
  $recipe_dir = DRUPAL_ROOT . '/../recipes/openintranet';
  if (!is_dir($recipe_dir)) {
    throw new \RuntimeException("Open Intranet recipe directory not found at: $recipe_dir");
  }

  $recipe = Recipe::createFromDirectory($recipe_dir);
  $operations = RecipeRunner::toBatchOperations($recipe);
  $operations[] = ['openintranet_download_webform_libraries', []];

  return [
    'operations' => $operations,
    'title' => t('Installing Open Intranet'),
    'progress_message' => t('Installing Open Intranet... @current out of @total steps.'),
    'error_message' => t('Open Intranet installation failed.'),
    'finished' => 'openintranet_recipe_finished',
  ];
}

/**
 * Applies the content recipe if selected.
 */
function openintranet_apply_content_recipe(array &$install_state): array {
  // Check if recipe is selected either via drush or form.
  if (empty($install_state['parameters']['recipes']) &&
    empty($install_state['forms']['install_configure_form']['enable_demo_content'])) {
    return [];
  }

  // default_content_blocks applies default_content first (content), then
  // places the demo custom blocks that content creates.
  $recipe_dir = DRUPAL_ROOT . '/../recipes/default_content_blocks';
  if (!is_dir($recipe_dir)) {
    throw new \RuntimeException("Open Intranet default content recipe directory not found at: $recipe_dir");
  }

  $recipe = Recipe::createFromDirectory($recipe_dir);
  $operations = RecipeRunner::toBatchOperations($recipe);

  $operations[] = ['openintranet_import_book_structure', []];
  $operations[] = ['openintranet_index_content', []];
  $operations[] = ['openintranet_index_site_map', []];
  $operations[] = ['openintranet_post_install_clean_up', []];

  // Directories to delete.
  $dirs = [
    DRUPAL_ROOT . '/private:',
    DRUPAL_ROOT . '/public:',
  ];

  /** @var \Drupal\Core\File\FileSystemInterface $file_system */
  $file_system = \Drupal::service('file_system');

  foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
      continue;
    }

    $file_system->deleteRecursive($dir);
  }

  return [
    'operations' => $operations,
    'title' => t('Installing demo content'),
    'init_message' => t('Starting demo content installation...'),
    'progress_message' => t('Installing demo content... @current out of @total steps.'),
    'error_message' => t('Demo content installation failed.'),
    'finished' => 'openintranet_content_recipe_finished',
  ];
}

/**
 * Applies the Mercury theme recipe.
 *
 * Installs openintranet_mercury next to the default theme without switching
 * to it. Runs after the content recipe: installing a theme copies the default
 * theme's block placements (openintranet_theme, set by the core recipe) into
 * the regions with the same machine names, including the demo content blocks.
 * A batch task like the other recipes, so the theme's config and the caches
 * are written by the same requests that apply recipes.
 */
function openintranet_apply_theme_recipe(array &$install_state): array {
  $recipe_dir = DRUPAL_ROOT . '/../recipes/openintranet_mercury';
  if (!is_dir($recipe_dir)) {
    throw new \RuntimeException("Open Intranet Mercury theme recipe directory not found at: $recipe_dir");
  }

  $recipe = Recipe::createFromDirectory($recipe_dir);
  $operations = RecipeRunner::toBatchOperations($recipe);
  $operations[] = ['openintranet_initialize_theme_blocks', ['openintranet_mercury']];

  return [
    'operations' => $operations,
    'title' => t('Installing the Mercury theme'),
    'progress_message' => t('Installing the Mercury theme... @current out of @total steps.'),
    'error_message' => t('Mercury theme installation failed.'),
    'finished' => 'openintranet_recipe_finished',
  ];
}

/**
 * Applies the Canvas recipe (openintranet_canvas).
 */
function openintranet_apply_canvas_recipe(array &$install_state): array {
  $recipe_dir = DRUPAL_ROOT . '/../recipes/openintranet_canvas';
  if (!is_dir($recipe_dir)) {
    throw new \RuntimeException("Open Intranet Canvas recipe directory not found at: $recipe_dir");
  }

  return [
    'operations' => RecipeRunner::toBatchOperations(Recipe::createFromDirectory($recipe_dir)),
    'title' => t('Installing Canvas'),
    'progress_message' => t('Installing Canvas... @current out of @total steps.'),
    'error_message' => t('Canvas installation failed.'),
    'finished' => 'openintranet_recipe_finished',
  ];
}

/**
 * Copies the default theme's block placements into a theme.
 *
 * A recipe installs themes while config is syncing, and the block module
 * skips its hook_themes_installed() block copy during a sync. Run the same
 * hook once the recipe has finished; it does nothing when the theme already
 * has blocks.
 *
 * @param string $theme
 *   The theme machine name.
 */
function openintranet_initialize_theme_blocks(string $theme): void {
  \Drupal::moduleHandler()->invoke('block', 'themes_installed', [[$theme]]);
}

/**
 * Updates event dates to random dates relative to now.
 *
 * Most events get dates 6-7 months in the future (upcoming).
 * Events with specific UUIDs get dates 3-9 months in the past (archived).
 */
function openintranet_update_event_dates(): void {
  // UUIDs of events that should appear as archived (past dates).
  $archived_event_uuids = [
    '9050bf63-c6b2-4443-8547-74174ea9673e',
    'fa796915-6897-48e0-a8aa-74a0ab296fa0',
    'd1796e6c-554c-458b-8c8c-9d98213b39c2',
  ];

  try {
    $query = \Drupal::entityQuery('node')
      ->condition('type', 'event')
      ->condition('status', 1)
      ->accessCheck(FALSE);
    $nids = $query->execute();

    if (empty($nids)) {
      return;
    }

    $nodes = \Drupal::entityTypeManager()
      ->getStorage('node')
      ->loadMultiple($nids);

    // Base date for upcoming events: 6 months from now.
    $future_base = new DrupalDateTime();
    $future_base->modify('+6 months');

    // Base date for archived events: 3 months ago.
    $past_base = new DrupalDateTime();
    $past_base->modify('-3 months');

    foreach ($nodes as $node) {
      $event_date = $node->get('field_event_date')->getValue();
      if (empty($event_date)) {
        continue;
      }

      $is_archived = in_array($node->uuid(), $archived_event_uuids, TRUE);
      $base_date = $is_archived ? clone $past_base : clone $future_base;

      $needs_update = FALSE;
      foreach ($event_date as $key => $date) {
        if (!empty($date['value'])) {
          // Random offset: 0-180 days for archived, 0-30 days for upcoming.
          $random_days = $is_archived ? mt_rand(0, 180) : mt_rand(0, 30);
          $date_obj = clone $base_date;
          // Archived events go further into the past.
          $date_obj->modify($is_archived ? "-$random_days days" : "+$random_days days");

          // Random hour between 9 and 17.
          $random_hour = mt_rand(9, 17);
          $date_obj->setTime($random_hour, 0);

          $event_date[$key]['value'] = $date_obj->format('Y-m-d\TH:i:s');
          $needs_update = TRUE;

          // Set end date to 1-3 hours after start date.
          if (!empty($date['end_value'])) {
            $end_date = clone $date_obj;
            $random_hours = mt_rand(1, 3);
            $end_date->modify("+$random_hours hours");
            $event_date[$key]['end_value'] = $end_date->format('Y-m-d\TH:i:s');
          }
        }
      }
      if ($needs_update) {
        $node->set('field_event_date', $event_date);
        $node->save();
      }
    }
  }
  catch (\Exception $e) {
    error_log("Error updating event dates: " . $e->getMessage());
  }
}

/**
 * Finished callback for content recipe.
 */
function openintranet_content_recipe_finished($success, $results, $operations) {
  if ($success) {
    try {
      // Clear all caches to ensure content is visible.
      drupal_flush_all_caches();

      // Update entity type definitions.
      $entityTypeManager = \Drupal::entityTypeManager();
      $entityTypeManager->clearCachedDefinitions();

      // Update entity schema if needed.
      $entityUpdateManager = \Drupal::entityDefinitionUpdateManager();
      $pendingUpdates = $entityUpdateManager->getChangeList();
      if (!empty($pendingUpdates)) {
        foreach ($entityUpdateManager->getChangeSummary() as $entity_type_id => $changes) {
          foreach ($changes as $change) {
            error_log("Applying entity schema update for $entity_type_id: $change");
          }
        }
        $entityUpdateManager->getChangeList();
      }

      // Update event dates.
      openintranet_update_event_dates();
    }
    catch (\Exception $e) {
      error_log("Non-critical error during content recipe cleanup: " . $e->getMessage());
    }
  }
  else {
    error_log("Content recipe application failed");
    if (!empty($results['errors'])) {
      foreach ($results['errors'] as $error) {
        error_log($error);
      }
    }
  }
}

/**
 * Batch operation finished callback.
 */
function openintranet_recipe_finished($success, $results, $operations) {
  if ($success) {
    error_log("Recipe applied successfully");
  }
  else {
    error_log("Recipe application failed");
    if (!empty($results['errors'])) {
      foreach ($results['errors'] as $error) {
        error_log($error);
      }
    }
  }
}

/**
 * Implements hook_form_FORM_ID_alter() for install_configure_form.
 */
function openintranet_form_install_configure_form_alter(&$form, FormStateInterface $form_state): void {
  // Hide the update notification setting (we enable update module later).
  $form['update_notifications']['#access'] = FALSE;
}

/**
 * Rebuilds node access grants when required by installed modules.
 */
function openintranet_rebuild_node_access(): void {
  if (function_exists('node_access_needs_rebuild') && node_access_needs_rebuild()) {
    node_access_rebuild();
  }
}

/**
 * Finish callback for the installer.
 */
function openintranet_install_finished(&$install_state) {
  openintranet_rebuild_node_access();
  \Drupal::messenger()->deleteAll();

  // Switch to the Open Intranet themes. A failure here must abort installation
  // instead of leaving a partially installed site that appears successful.
  \Drupal::service('theme_installer')->install(['openintranet_theme']);
  \Drupal::service('theme_installer')->install(['gin']);
  \Drupal::configFactory()
    ->getEditable('system.theme')
    ->set('default', 'openintranet_theme')
    ->set('admin', 'gin')
    ->save();

  // Block plugin definitions are cached without cache tags, so the derivatives
  // for content blocks imported by a recipe are missing from the cached list
  // that was built earlier, while the recipe was importing block configuration.
  // Nothing invalidates that list on block content save, so rebuild it here, in
  // the last install task, after every recipe batch has finished. Markup that
  // was already built from the incomplete list has to go as well, otherwise the
  // "broken or missing" placeholder survives in the render cache.
  \Drupal::service('plugin.manager.block')->clearCachedDefinitions();
  Cache::invalidateTags(['rendered']);

  openintranet_clear_persistent_caches();

  // Load user 1 and log them in.
  $user = User::load(1);
  if ($user) {
    user_login_finalize($user);
  }
}

/**
 * Empties the database cache bins at the end of the installation.
 *
 * The installer swaps every cache backend for a memory backend
 * (NormalInstallerServiceProvider), so its cache clears never reach the
 * database cache tables. Those tables keep entries written while the recipes
 * were applied, e.g. a core.extension without the theme the last recipe
 * installed, and the first requests of the new site would read them (pages
 * failing until "drush cr"). Clear them as a cache rebuild would; the
 * last-write marker makes APCu copies (chained fast backend) outdated too.
 */
function openintranet_clear_persistent_caches(): void {
  $database_cache = \Drupal::service('cache.backend.database');
  $now = round(microtime(TRUE) + 1, 3);
  foreach (\Drupal::getContainer()->getParameter('cache_bins') as $bin) {
    $backend = $database_cache->get($bin);
    $backend->deleteAll();
    $backend->set(ChainedFastBackend::LAST_WRITE_TIMESTAMP_PREFIX . $bin, $now);
  }
}

/**
 * Custom submit handler to update the site email.
 */
function openintranet_update_site_mail(array &$form, FormStateInterface $form_state): void {
  \Drupal::configFactory()
    ->getEditable('system.site')
    ->set('mail', $form_state->getValue(['admin_account', 'account', 'mail']))
    ->save();
}

/**
 * Submit handler to store form values.
 */
function openintranet_install_configure_form_submit(array &$form, FormStateInterface $form_state): void {
  global $install_state;

  // Store the values in install_state for later use.
  $install_state['forms']['install_configure_form'] = [
    'account' => [
      'name' => $form_state->getValue(['admin_account', 'account', 'name']),
      'mail' => $form_state->getValue(['admin_account', 'account', 'mail']),
      'pass' => $form_state->getValue(['admin_account', 'account', 'pass']),
    ],
  ];
}

/**
 * Indexes the content after recipe application.
 */
function openintranet_index_content($context): void {
  try {
    // Execute drush sapi-i command.
    $process = new Process(['drush', 'sapi-i', '--yes']);
    $process->setWorkingDirectory(DRUPAL_ROOT);
    $process->run();

    if (!$process->isSuccessful()) {
      throw new \Exception($process->getErrorOutput());
    }

    $context['message'] = t('Content indexed successfully');
  }
  catch (\Exception $e) {
    \Drupal::messenger()->addError(t('Error indexing content: @error', ['@error' => $e->getMessage()]));
  }
}

/**
 * Indexes the site map after recipe application.
 */
function openintranet_index_site_map($context): void {
  try {
    // Execute drush ssg command.
    $process = new Process(['drush', 'ssg', '--yes']);
    $process->setWorkingDirectory(DRUPAL_ROOT);
    $process->run();

    if (!$process->isSuccessful()) {
      throw new \Exception($process->getErrorOutput());
    }

    $context['message'] = t('Sitemap indexed successfully');
  }
  catch (\Exception $e) {
    \Drupal::messenger()->addError(t('Error indexing sitemap: @error', ['@error' => $e->getMessage()]));
  }
}

/**
 * Cleans up after installation by deleting specific directories.
 */
function openintranet_post_install_clean_up($context): void {
  // Directories to delete.
  $dirs = [
    DRUPAL_ROOT . '/private:',
    DRUPAL_ROOT . '/public:',
  ];

  /** @var \Drupal\Core\File\FileSystemInterface $file_system */
  $file_system = \Drupal::service('file_system');

  foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
      continue;
    }

    $file_system->deleteRecursive($dir);
  }

  $context['message'] = t('Cleaning after installation.');
}

/**
 * Webform libraries download recipe application.
 */
function openintranet_download_webform_libraries($context): void {
  try {
    // Execute drush webform:libraries:download command.
    $process = new Process(['drush', 'webform:libraries:download', '--yes']);
    $process->setWorkingDirectory(DRUPAL_ROOT);
    $process->run();

    if (!$process->isSuccessful()) {
      throw new \Exception($process->getErrorOutput());
    }

    $context['message'] = t('Webform libraries downloaded successfully');
  }
  catch (\Exception $e) {
    \Drupal::messenger()->addError(t('Error downloading libraries: @error', ['@error' => $e->getMessage()]));
  }
}

/**
 * Batch operation to import book structure after content import.
 *
 * @param array $context
 *   Batch context.
 */
function openintranet_import_book_structure(array &$context): void {
  $result = \Drupal::service('openintranet_core.book_structure_importer')->import();

  $context['message'] = t(
    'Book structure imported: @i link(s), @s skipped.',
    ['@i' => $result['imported'], '@s' => $result['skipped']],
  );
}
