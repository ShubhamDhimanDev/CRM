<?php

namespace App\Modules\Contacts\Data;

use App\Modules\Platform\Data\RecordIds;

/**
 * What a participant did when a contact was erased (DES-0013).
 */
final readonly class ErasedRecords
{
    /**
     * @param  RecordIds  $erased  Records whose names and values also leave the audit log
     * @param  RecordIds  $kept  Documents that stay with the customer's name, such as issued invoices
     * @param  list<string>  $keptAttributes  Attributes of those documents that were removed all the same
     * @param  list<string>  $files  Paths on the private disk to delete after the transaction
     */
    public function __construct(
        public RecordIds $erased = new RecordIds,
        public RecordIds $kept = new RecordIds,
        public array $keptAttributes = [],
        public array $files = [],
    ) {}
}
