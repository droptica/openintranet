<?php

declare(strict_types=1);

namespace Drupal\openintranet_engagement\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\TableSort;
use Drupal\openintranet_engagement\Service\OiEngagementReporterInterface;
use Drupal\openintranet_engagement\Service\OiEngagementSegmenterInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for the user list page.
 */
final class UserListController extends ControllerBase implements ContainerInjectionInterface {

  /**
   * Constructs the UserListController.
   *
   * @param \Drupal\openintranet_engagement\Service\OiEngagementReporterInterface $reporter
   *   The reporter service.
   * @param \Drupal\openintranet_engagement\Service\OiEngagementSegmenterInterface $segmenter
   *   The segmenter service.
   * @param \Drupal\Core\Pager\PagerManagerInterface $pagerManager
   *   The pager manager.
   */
  public function __construct(
    private readonly OiEngagementReporterInterface $reporter,
    private readonly OiEngagementSegmenterInterface $segmenter,
    private readonly PagerManagerInterface $pagerManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('openintranet_engagement.reporter'),
      $container->get('openintranet_engagement.segmenter'),
      $container->get('pager.manager'),
    );
  }

  /**
   * Displays the user list.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return array
   *   The render array.
   */
  public function listing(Request $request): array {
    $segment = $request->query->get('segment', '');
    $page = max(0, (int) $request->query->get('page', 0));

    $segmentTitles = ['' => $this->t('All Segments')];
    foreach ($this->segmenter->getAllSegments() as $key => $def) {
      $segmentTitles[$key] = $def['icon'] . ' ' . $def['label'];
    }
    $segmentLinks = [];
    foreach ($segmentTitles as $key => $title) {
      $segmentLinks[$key] = [
        'title' => $title,
        'url' => Url::fromRoute('openintranet_engagement.users', [], ['query' => $key === '' ? [] : ['segment' => $key]]),
        'attributes' => $key === $segment ? ['aria-current' => 'page'] : [],
      ];
    }

    // Sort fields are columns of the score table, which only a segment's
    // list is sorted by.
    $header = [
      ['data' => $this->t('User')],
      ['data' => $this->t('Segment')],
      ['data' => $this->t('R'), 'field' => 'recency_score'],
      ['data' => $this->t('F'), 'field' => 'frequency_score'],
      ['data' => $this->t('V'), 'field' => 'value_score'],
      ['data' => $this->t('Total'), 'field' => 'total_score', 'sort' => 'desc'],
      ['data' => $this->t('Last Active'), 'field' => 'last_activity'],
      ['data' => $this->t('Actions')],
    ];

    // Get users based on filter.
    if ($segment) {
      $sort = TableSort::getContextFromRequest($header, $request);
      $result = $this->reporter->getUsersBySegment($segment, $page, 50, $sort['sql'] ?? 'total_score', $sort['sort']);
      $this->pagerManager->createPager($result['total'], $result['per_page']);
    }
    else {
      $header = array_map(
        static fn (array $cell): array => array_diff_key($cell, ['field' => TRUE, 'sort' => TRUE]),
        $header,
      );
      // Get all users - use top users method with high limit.
      $result = [
        'users' => $this->reporter->getTopUsers(1000),
        'total' => count($this->reporter->getTopUsers(10000)),
        'page' => $page,
        'per_page' => 50,
        'pages' => 1,
      ];
    }

    $rows = [];
    foreach ($result['users'] as $user) {
      $segmentDef = $this->segmenter->getSegmentDefinition($user['segment']);

      $rows[] = [
        $user['name'],
        [
          'data' => $segmentDef['icon'] . ' ' . $segmentDef['label'],
          'style' => 'color: ' . $segmentDef['color'],
        ],
        $user['recency_score'],
        $user['frequency_score'],
        $user['value_score'],
        $user['total_score'],
        $user['last_activity'] ? date('Y-m-d H:i', (int) $user['last_activity']) : '-',
        [
          'data' => [
            '#type' => 'link',
            '#title' => $this->t('View'),
            '#url' => Url::fromRoute('openintranet_engagement.user_detail', ['user' => $user['user_id']]),
          ],
        ],
      ];
    }

    $build = [];

    $build['segments'] = [
      '#theme' => 'links',
      '#links' => $segmentLinks,
      '#attributes' => ['class' => ['engagement-filters']],
      '#attached' => ['library' => ['openintranet_engagement/dashboard']],
    ];

    $build['table'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No users found.'),
      '#attributes' => ['class' => ['engagement-user-list']],
    ];

    $build['pager'] = [
      '#type' => 'pager',
    ];

    return $build;
  }

}
