<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\search_api\IndexInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs a Search API full-text query on behalf of an account.
 */
final class IndexSearch implements IndexSearchInterface {

  /**
   * The index field with each item's languages, as the site search uses it.
   */
  private const string LANGUAGE_FIELD = 'language_with_fallback';

  /**
   * The query option with the account whose access the results respect.
   */
  private const string ACCESS_ACCOUNT_OPTION = 'search_api_access_account';

  /**
   * How the words of a query combine.
   */
  private const string CONJUNCTION = 'OR';

  /**
   * The operator of a condition that names none.
   */
  private const string DEFAULT_OPERATOR = '=';

  /**
   * The entity type ID of search indexes.
   */
  private const string INDEX_ENTITY_TYPE = 'search_api_index';

  /**
   * Constructs the search.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   * @param \Psr\Log\LoggerInterface $logger
   *   The module's logger.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LanguageManagerInterface $languageManager,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function search(string $index_id, string $keys, AccountInterface $account, int $range, array $conditions = []): array {
    $index = $this->index($index_id);

    if (NULL === $index) {
      return [];
    }

    $query = $index->query()->range(0, $range);
    $query->setOption(self::ACCESS_ACCOUNT_OPTION, $account);

    if ('' !== trim($keys)) {
      $query->getParseMode()->setConjunction(self::CONJUNCTION);
      $query->keys($keys);
    }

    if (NULL !== $index->getField(self::LANGUAGE_FIELD)) {
      $query->addCondition(self::LANGUAGE_FIELD, $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId());
    }

    foreach ($conditions as $condition) {
      $query->addCondition($condition[0], $condition[1], $condition[2] ?? self::DEFAULT_OPERATOR);
    }

    $entities = [];

    foreach ($query->execute()->getResultItems() as $item) {
      $entity = $item->getOriginalObject()?->getValue();

      if (
        FALSE === $entity instanceof ContentEntityInterface
        || TRUE === isset($entities[$entity->getEntityTypeId() . ':' . $entity->id()])
        || FALSE === $entity->access(Assistant::VIEW_OPERATION, $account)
      ) {
        continue;
      }

      $entities[$entity->getEntityTypeId() . ':' . $entity->id()] = $entity;
    }

    return array_values($entities);
  }

  /**
   * Loads an enabled index.
   *
   * @param string $index_id
   *   The Search API index ID.
   *
   * @return \Drupal\search_api\IndexInterface|null
   *   The index; NULL when it is missing or disabled.
   */
  private function index(string $index_id): ?IndexInterface {
    $index = $this->entityTypeManager->getStorage(self::INDEX_ENTITY_TYPE)->load($index_id);

    if (
      $index instanceof IndexInterface
      && TRUE === $index->status()
    ) {
      return $index;
    }

    $this->logger->warning('The search index @index is missing or disabled, so the assistant cannot search it.', ['@index' => $index_id]);

    return NULL;
  }

}
