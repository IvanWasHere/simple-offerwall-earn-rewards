<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\AuditLog;

if (!defined('ABSPATH')) {
  exit();
}

/** Every admin action writes here (§5.11, §16). */
class AuditService
{
  public static function log(string $action, ?string $targetType = null, ?int $targetId = null, array $detail = [], ?string $actorType = null, ?int $actorId = null): void
  {
    if ($actorType === null) {
      [$actorType, $actorId] = \SimpleOfferwall\Support\AdminGate::actor();
    }
    try {
      AuditLog::insertRow([
        'actor_type' => $actorType,
        'actor_id' => $actorId,
        'action' => substr($action, 0, 80),
        'target_type' => $targetType,
        'target_id' => $targetId,
        'detail' => $detail ?: null,
        'created_at' => current_time('mysql'),
      ]);
    } catch (\Throwable $e) {
      \SimpleOfferwall\Support\Log::error('audit log failed: ' . $e->getMessage());
    }
  }
}
