<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

/**
 * Knowledge area helpers (search page) used by ContentHooks.
 */
trait KnowledgeTrait {

  /**
   * Exposed forms of the search pages, keyed by form id.
   */
  protected static array $searchPageForms = [
    'views-exposed-form-search-content-page-1',
    'views-exposed-form-taxonomy-term-search-page-1',
  ];

  /**
   * Search page filters: visible labels, a search input, a search landmark.
   */
  protected function alterSearchPageForm(array &$form): void {
    if (!in_array($form['#id'] ?? NULL, static::$searchPageForms, TRUE)) {
      return;
    }
    $form['#attributes']['class'][] = 'search-page-form';
    $form['#attributes']['role'] = 'search';
    $form['#attributes']['aria-label'] = $this->t('Search content');
    if (isset($form['search_api_fulltext'])) {
      $form['search_api_fulltext']['#type'] = 'search';
      $form['search_api_fulltext']['#title'] = $this->t('Search for');
      $form['search_api_fulltext']['#title_display'] = 'before';
      $form['search_api_fulltext']['#attributes']['placeholder'] = $this->t('Keywords');
    }
    if (isset($form['type'])) {
      $form['type']['#title'] = $this->t('Content type');
      $form['type']['#title_display'] = 'before';
    }
    if (isset($form['actions']['submit'])) {
      $form['actions']['submit']['#value'] = $this->t('Search');
    }
  }

}
