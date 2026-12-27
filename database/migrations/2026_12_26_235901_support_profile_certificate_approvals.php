<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Keep original service grants without rewriting immutable review events.
        DB::statement(<<<'SQL'
            ALTER TABLE certificate_review_events DROP CHECK cert_review_event_check,
            ADD CONSTRAINT cert_review_event_check CHECK (
                event_type IN ('submitted','checked','returned','approved','approval_invalidated','published','superseded','cancelled')
                AND (
                    (event_type <> 'approved' AND technical_authorization_id IS NULL AND authorization_snapshot IS NULL)
                    OR (event_type = 'approved' AND JSON_TYPE(authorization_snapshot) = 'OBJECT' AND (
                        (technical_authorization_id IS NOT NULL
                            AND JSON_CONTAINS_PATH(authorization_snapshot, 'one', '$.mode', '$.version') = 0)
                        OR (
                            JSON_TYPE(authorization_snapshot->'$.version') = 'INTEGER'
                            AND authorization_snapshot->'$.version' > 0
                            AND authorization_snapshot->>'$.permission' = 'certificates.approve'
                            AND authorization_snapshot->'$.tenant_user_id' = actor_membership_id
                            AND (
                                (authorization_snapshot->>'$.mode' = 'profile' AND technical_authorization_id IS NULL
                                    AND JSON_CONTAINS_PATH(authorization_snapshot, 'one', '$.id') = 0)
                                OR (authorization_snapshot->>'$.mode' = 'service' AND technical_authorization_id IS NOT NULL
                                    AND authorization_snapshot->'$.id' = technical_authorization_id)
                            )
                        )
                    ))
                ) IS TRUE
                AND ((event_type='submitted' AND content_snapshot IS NOT NULL) OR (event_type<>'submitted' AND content_snapshot IS NULL))
                AND (event_type NOT IN ('returned','approval_invalidated','superseded','cancelled') OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason))>0))
            )
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve o histórico de aprovações por perfil e por serviço.');
    }
};
