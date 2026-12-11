<?php

namespace App\Modules\Platform\Enums;

/**
 * Keys Platform stores in Laravel's hidden Context (DES-0003 "Request metadata").
 *
 * Hidden Context is carried into queued jobs, so work started by a request
 * keeps its request id, IP address, user agent and actor.
 */
enum ContextKey: string
{
    /**
     * The UUID of the request that started the work.
     */
    case RequestId = 'platform.request_id';

    /**
     * The client IP address of that request.
     */
    case IpAddress = 'platform.ip_address';

    /**
     * The client user agent of that request, truncated to 255 characters.
     */
    case UserAgent = 'platform.user_agent';

    /**
     * The id of the user signed in when a job was dispatched; set only in the job's copy of the Context.
     */
    case ActorId = 'platform.actor_id';

    /**
     * The audit source value; webhook processing sets `webhook` (DES-0004).
     */
    case AuditSource = 'platform.audit_source';

    /**
     * The Artisan command or queued job name, used as the label of a system actor.
     */
    case Origin = 'platform.origin';
}
