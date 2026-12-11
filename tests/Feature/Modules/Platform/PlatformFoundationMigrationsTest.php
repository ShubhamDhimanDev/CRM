<?php

use Illuminate\Support\Facades\Schema;

/*
 * Schema contract of the Platform foundation migrations (TASK-0014): the tables and
 * key columns from DES-0002, DES-0003 and DES-0005, the indexes the designed queries
 * rely on, and the delete rule of every foreign key.
 */

test('the :dataset table has its designed columns', function (string $table, array $columns) {
    expect(Schema::hasTable($table))->toBeTrue()
        ->and(Schema::hasColumns($table, $columns))->toBeTrue();
})->with([
    'settings' => ['settings', ['id', 'group', 'payload', 'updated_by', 'created_at', 'updated_at']],
    'teams' => ['teams', ['id', 'name', 'type', 'parent_id', 'archived_at', 'created_at', 'updated_at']],
    'team_user' => ['team_user', ['id', 'team_id', 'user_id', 'is_manager', 'created_at', 'updated_at']],
    'users' => ['users', ['primary_team_id', 'deactivated_at']],
    'invitations' => ['invitations', [
        'id', 'email', 'name', 'role_names', 'team_ids', 'primary_team_id', 'token_hash', 'invited_by',
        'expires_at', 'accepted_at', 'accepted_user_id', 'revoked_at', 'created_at', 'updated_at',
    ]],
    'audit_logs' => ['audit_logs', [
        'id', 'occurred_at', 'event', 'actor_type', 'actor_id', 'actor_label', 'subject_type', 'subject_id',
        'subject_label', 'diff', 'context', 'source', 'request_id', 'ip_address', 'user_agent',
    ]],
    'custom_fields' => ['custom_fields', [
        'id', 'entity', 'key', 'label', 'type', 'config', 'options', 'is_required', 'help_text', 'group',
        'position', 'show_on_documents', 'archived_at', 'created_by', 'updated_by', 'created_at', 'updated_at',
    ]],
    'custom_field_values' => ['custom_field_values', [
        'id', 'field_id', 'entity_id', 'value_string', 'value_number', 'value_date', 'value_bool',
        'created_at', 'updated_at',
    ]],
    'custom_field_multi_values' => ['custom_field_multi_values', ['id', 'field_id', 'entity_id', 'value']],
    'tags' => ['tags', ['id', 'name', 'normalized_name', 'colour', 'created_by', 'created_at', 'updated_at']],
    'taggables' => ['taggables', ['id', 'tag_id', 'taggable_type', 'taggable_id', 'created_at']],
    'saved_views' => ['saved_views', [
        'id', 'list_key', 'key', 'name', 'visibility', 'owner_id', 'filters', 'columns', 'sort', 'position',
        'created_at', 'updated_at',
    ]],
]);

test('audit_logs has no created_at or updated_at column', function () {
    expect(Schema::hasColumn('audit_logs', 'updated_at'))->toBeFalse()
        ->and(Schema::hasColumn('audit_logs', 'created_at'))->toBeFalse();
});

test('the :dataset index exists', function (string $table, array $columns, bool $unique) {
    $matching = collect(Schema::getIndexes($table))
        ->filter(fn (array $index): bool => $index['columns'] === $columns && $index['unique'] === $unique);

    expect($matching)->not->toBeEmpty();
})->with([
    'settings (group) unique' => ['settings', ['group'], true],
    'settings (updated_by)' => ['settings', ['updated_by'], false],
    'teams (parent_id)' => ['teams', ['parent_id'], false],
    'team_user (team_id, user_id) unique' => ['team_user', ['team_id', 'user_id'], true],
    'team_user (user_id, team_id)' => ['team_user', ['user_id', 'team_id'], false],
    'users (primary_team_id)' => ['users', ['primary_team_id'], false],
    'invitations (email)' => ['invitations', ['email'], false],
    'invitations (token_hash) unique' => ['invitations', ['token_hash'], true],
    'invitations (primary_team_id)' => ['invitations', ['primary_team_id'], false],
    'invitations (invited_by)' => ['invitations', ['invited_by'], false],
    'invitations (accepted_user_id)' => ['invitations', ['accepted_user_id'], false],
    'audit_logs (occurred_at)' => ['audit_logs', ['occurred_at'], false],
    'audit_logs (event, id)' => ['audit_logs', ['event', 'id'], false],
    'audit_logs (actor_id, id)' => ['audit_logs', ['actor_id', 'id'], false],
    'audit_logs (subject_type, id)' => ['audit_logs', ['subject_type', 'id'], false],
    'audit_logs (subject_type, subject_id, id)' => ['audit_logs', ['subject_type', 'subject_id', 'id'], false],
    'custom_fields (entity, key) unique' => ['custom_fields', ['entity', 'key'], true],
    'custom_fields (entity, position)' => ['custom_fields', ['entity', 'position'], false],
    'custom_fields (created_by)' => ['custom_fields', ['created_by'], false],
    'custom_fields (updated_by)' => ['custom_fields', ['updated_by'], false],
    'custom_field_values (field_id, entity_id) unique' => ['custom_field_values', ['field_id', 'entity_id'], true],
    'custom_field_values (field_id, value_string, entity_id)' => ['custom_field_values', ['field_id', 'value_string', 'entity_id'], false],
    'custom_field_values (field_id, value_number, entity_id)' => ['custom_field_values', ['field_id', 'value_number', 'entity_id'], false],
    'custom_field_values (field_id, value_date, entity_id)' => ['custom_field_values', ['field_id', 'value_date', 'entity_id'], false],
    'custom_field_values (field_id, value_bool, entity_id)' => ['custom_field_values', ['field_id', 'value_bool', 'entity_id'], false],
    'custom_field_multi_values (field_id, entity_id, value) unique' => ['custom_field_multi_values', ['field_id', 'entity_id', 'value'], true],
    'custom_field_multi_values (field_id, value, entity_id)' => ['custom_field_multi_values', ['field_id', 'value', 'entity_id'], false],
    'tags (normalized_name) unique' => ['tags', ['normalized_name'], true],
    'tags (created_by)' => ['tags', ['created_by'], false],
    'taggables (tag_id, taggable_type, taggable_id) unique' => ['taggables', ['tag_id', 'taggable_type', 'taggable_id'], true],
    'taggables (taggable_type, taggable_id, tag_id)' => ['taggables', ['taggable_type', 'taggable_id', 'tag_id'], false],
    'saved_views (list_key, visibility, position)' => ['saved_views', ['list_key', 'visibility', 'position'], false],
    'saved_views (list_key, key) unique' => ['saved_views', ['list_key', 'key'], true],
    'saved_views (owner_id, list_key)' => ['saved_views', ['owner_id', 'list_key'], false],
]);

test('the :dataset foreign key has its designed delete rule', function (string $table, string $column, string $foreignTable, string $onDelete) {
    $foreignKey = collect(Schema::getForeignKeys($table))
        ->first(fn (array $key): bool => $key['columns'] === [$column]);

    expect($foreignKey)->not->toBeNull()
        ->and($foreignKey['foreign_table'])->toBe($foreignTable)
        ->and($foreignKey['foreign_columns'])->toBe(['id'])
        ->and(strtolower($foreignKey['on_delete']))->toBe($onDelete);
})->with([
    'settings.updated_by' => ['settings', 'updated_by', 'users', 'restrict'],
    'teams.parent_id' => ['teams', 'parent_id', 'teams', 'restrict'],
    'team_user.team_id' => ['team_user', 'team_id', 'teams', 'restrict'],
    'team_user.user_id' => ['team_user', 'user_id', 'users', 'cascade'],
    'users.primary_team_id' => ['users', 'primary_team_id', 'teams', 'restrict'],
    'invitations.primary_team_id' => ['invitations', 'primary_team_id', 'teams', 'restrict'],
    'invitations.invited_by' => ['invitations', 'invited_by', 'users', 'restrict'],
    'invitations.accepted_user_id' => ['invitations', 'accepted_user_id', 'users', 'restrict'],
    'audit_logs.actor_id' => ['audit_logs', 'actor_id', 'users', 'restrict'],
    'custom_fields.created_by' => ['custom_fields', 'created_by', 'users', 'restrict'],
    'custom_fields.updated_by' => ['custom_fields', 'updated_by', 'users', 'restrict'],
    'custom_field_values.field_id' => ['custom_field_values', 'field_id', 'custom_fields', 'restrict'],
    'custom_field_multi_values.field_id' => ['custom_field_multi_values', 'field_id', 'custom_fields', 'restrict'],
    'tags.created_by' => ['tags', 'created_by', 'users', 'restrict'],
    'taggables.tag_id' => ['taggables', 'tag_id', 'tags', 'cascade'],
    'saved_views.owner_id' => ['saved_views', 'owner_id', 'users', 'restrict'],
]);
