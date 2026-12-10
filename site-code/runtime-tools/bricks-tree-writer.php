<?php
declare(strict_types=1);

final class VgBricksTreeWriterException extends RuntimeException
{
}

/**
 * Plan validation and compare-before/save/readback checks for the VGN-5B Bricks edit.
 * The WordPress and Bricks calls stay in write-bricks-tree.php.
 */
final class VgBricksTreeWriter
{
    public const TARGET = 'vgnova-local-10039';
    public const BRICKS_VERSION = '2.4.5';
    public const VGN86_PROFILE = 'vgn86-single-product-124';
    public const VGN86_REFINEMENT_PROFILE = 'vgn86-alpha-boston-124';
    public const VGN86_BRICKS_VERSION = '2.5';
    public const VGN86_TEMPLATE_ID = 124;
    public const VGN86_TEMPLATE_TYPE = 'wc_product';

    private const VGN86_REFINEMENT_BEFORE_SHA256 = 'cfbcb2a6234e94e8bdab4a65c264007a334b23d809298137a60855f144925d2f';
    private const VGN86_REFINEMENT_AFTER_SHA256 = 'c111418003d572a1b660ae8bd1f41a4da430f38e2ddbee66eb92a94f81ba3902';

    /**
     * Template hooks and the canonical People and Source Event sections. The VGN-86 profile may not add,
     * remove, move, rename or modify these elements, and may not list them as changed.
     */
    public const VGN86_PROTECTED_IDS = [
        '39992b', 'a6755e', 'a750e3', '6ba902', 'be747e',
        'vgpr00', 'vgpr01', 'vgpr02', 'vgpr03', 'vgpr04',
        'vgpr10', 'vgpr11', 'vgpr12', 'vgpr13', 'vgpr14',
    ];

    /** Native Bricks element names the VGN-86 profile may add. Custom code elements are never addable. */
    public const VGN86_ADDABLE_NAMES = [
        'block', 'container', 'div', 'heading', 'product-additional-information', 'product-content',
        'product-gallery', 'product-reviews', 'product-stock', 'tabs-nested', 'text', 'text-basic',
    ];

    /** @var array<int,string> */
    private const TARGET_POST_TYPES = [
        933 => 'page',
        1733 => 'bricks_template',
    ];

    private const MAX_PLAN_BYTES = 4_194_304;
    private const MAX_TREE_NODES = 1200;
    private const MAX_TREE_DEPTH = 40;

    /** @return array<string,mixed> */
    public static function loadPrivatePlan(string $path, string $expectedSha256): array
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $expectedSha256) !== 1) {
            throw new VgBricksTreeWriterException('Invalid plan SHA-256 argument.');
        }
        if (! str_starts_with($path, DIRECTORY_SEPARATOR) || str_contains($path, "\0") || is_link($path)) {
            throw new VgBricksTreeWriterException('Plan path must be an absolute, non-symlink file.');
        }

        $canonicalPath = realpath($path);
        $pathStat = @lstat($path);
        if (! is_string($canonicalPath)
            || $canonicalPath !== $path
            || ! is_array($pathStat)
            || ($pathStat['mode'] & 0170000) !== 0100000
            || ! function_exists('posix_geteuid')
            || ($pathStat['uid'] ?? null) !== posix_geteuid()
            || (($pathStat['mode'] & 0077) !== 0)
            || ($pathStat['size'] ?? self::MAX_PLAN_BYTES + 1) > self::MAX_PLAN_BYTES) {
            throw new VgBricksTreeWriterException('Plan file must be a private, owner-controlled regular file no larger than 4 MiB.');
        }

        $handle = @fopen($path, 'rb');
        if (! is_resource($handle)) {
            throw new VgBricksTreeWriterException('Plan file could not be opened.');
        }

        try {
            $handleStat = fstat($handle);
            if (! is_array($handleStat)
                || ($handleStat['dev'] ?? null) !== ($pathStat['dev'] ?? null)
                || ($handleStat['ino'] ?? null) !== ($pathStat['ino'] ?? null)) {
                throw new VgBricksTreeWriterException('Plan file changed while it was opened.');
            }

            $contents = stream_get_contents($handle, self::MAX_PLAN_BYTES + 1);
        } finally {
            fclose($handle);
        }

        if (! is_string($contents) || strlen($contents) > self::MAX_PLAN_BYTES) {
            throw new VgBricksTreeWriterException('Plan file is unreadable or exceeds 4 MiB.');
        }
        if (! hash_equals($expectedSha256, hash('sha256', $contents))) {
            throw new VgBricksTreeWriterException('Plan file SHA-256 does not match the reviewed invocation.');
        }

        try {
            $plan = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new VgBricksTreeWriterException('Plan file is not valid JSON.');
        }

        if (! is_array($plan)) {
            throw new VgBricksTreeWriterException('Plan root must be a JSON object.');
        }

        return $plan;
    }

    public static function treeSha256(array $tree): string
    {
        return hash('sha256', serialize($tree));
    }

    public static function reviewedReferenceGeneration(mixed $reviewed, mixed $status): int
    {
        if (! is_string($reviewed) || preg_match('/\A(?:0|[1-9][0-9]*)\z/', $reviewed) !== 1) {
            throw new VgBricksTreeWriterException('Reviewed Bricks reference generation must be a nonnegative integer.');
        }
        if (! is_array($status) || ! is_int($status['generation'] ?? null) || $status['generation'] < 0
            || ! is_bool($status['complete'] ?? null)) {
            throw new VgBricksTreeWriterException('Native Bricks reference generation or status is unavailable.');
        }
        if (! $status['complete']) {
            throw new VgBricksTreeWriterException('A Bricks reference rename is pending.');
        }
        if ((string) $status['generation'] !== $reviewed) {
            throw new VgBricksTreeWriterException('Live Bricks reference generation drifted from the reviewed value.');
        }

        return $status['generation'];
    }

    /** @return array<string,int|string> */
    public static function nativeSaveRequest(
        int $postId,
        ?string $templateType,
        string $nonce,
        string $slashedContent,
        ?int $referenceGeneration = null
    ): array {
        $request = ['postId' => $postId, 'nonce' => $nonce, 'content' => $slashedContent];
        if ($templateType !== null) {
            $request['templateType'] = $templateType;
        }
        if ($referenceGeneration !== null) {
            $request['referenceRenameGeneration'] = $referenceGeneration;
        }
        return $request;
    }

    /** @return array{stage:string,native_code:?string} */
    public static function nativeSaveResponse(string|false $output): array
    {
        $result = is_string($output) ? json_decode(trim($output), true) : null;
        if (($result['success'] ?? null) === true) {
            return ['stage' => 'persisted_readback', 'native_code' => null];
        }
        if (($result['success'] ?? null) !== false) {
            return ['stage' => 'native_save_uncertain', 'native_code' => null];
        }

        $code = $result['data']['code'] ?? null;
        $allowed = [
            'bricks_invalid_datepicker_interval',
            'builder_save_busy',
            'builder_save_reference_generation_changed',
            'builder_save_reference_repair_pending',
            'builder_save_reference_storage_failed',
            'builder_save_css_update_pending',
        ];
        return ['stage' => 'native_handler_rejection', 'native_code' => in_array($code, $allowed, true) ? $code : null];
    }

    /** @param array<string,mixed> $plan
     *  @return array<int,array<string,mixed>>
     */
    public static function validatePlan(array $plan): array
    {
        self::assertExactKeys($plan, ['schema_version', 'target', 'bricks_version', 'documents'], 'plan');
        if (($plan['schema_version'] ?? null) !== 1
            || ($plan['target'] ?? null) !== self::TARGET
            || ($plan['bricks_version'] ?? null) !== self::BRICKS_VERSION
            || ! is_array($plan['documents'] ?? null)
            || ! array_is_list($plan['documents'])
            || count($plan['documents']) !== count(self::TARGET_POST_TYPES)) {
            throw new VgBricksTreeWriterException('Plan must bind Bricks 2.4.5 and both approved VGN-5B documents.');
        }

        $documents = [];
        foreach ($plan['documents'] as $document) {
            if (! is_array($document)) {
                throw new VgBricksTreeWriterException('Each document plan must be a JSON object.');
            }
            self::assertExactKeys(
                $document,
                ['post_id', 'post_type', 'template_type', 'before_sha256', 'after_sha256', 'before_elements', 'allowed_changed_ids', 'allowed_added_ids', 'elements'],
                'document'
            );

            $postId = $document['post_id'] ?? null;
            if (! is_int($postId) || ! array_key_exists($postId, self::TARGET_POST_TYPES) || isset($documents[$postId])) {
                throw new VgBricksTreeWriterException('Plan contains an unknown or duplicate Bricks target.');
            }
            if (($document['post_type'] ?? null) !== self::TARGET_POST_TYPES[$postId]) {
                throw new VgBricksTreeWriterException('Plan post type does not match the approved Bricks target.');
            }

            if ($postId === 1733) {
                if (! is_string($document['template_type'] ?? null)
                    || $document['template_type'] === ''
                    || in_array($document['template_type'], ['header', 'footer'], true)) {
                    throw new VgBricksTreeWriterException('Course template plan must include its current Bricks template type.');
                }
            } elseif (($document['template_type'] ?? null) !== null) {
                throw new VgBricksTreeWriterException('Vriendinne page plan must not set a template type.');
            }

            foreach (['before_sha256', 'after_sha256'] as $digestKey) {
                if (! is_string($document[$digestKey] ?? null) || preg_match('/\A[a-f0-9]{64}\z/', $document[$digestKey]) !== 1) {
                    throw new VgBricksTreeWriterException('Document plan has an invalid tree SHA-256.');
                }
            }

            $beforeElements = $document['before_elements'] ?? null;
            $elements = $document['elements'] ?? null;
            if (! is_array($beforeElements) || ! is_array($elements)) {
                throw new VgBricksTreeWriterException('Planned Bricks tree must be an array.');
            }
            self::validateTree($beforeElements, 'planned before tree');
            self::validateTree($elements, 'planned tree');
            if (! hash_equals($document['before_sha256'], self::treeSha256($beforeElements))) {
                throw new VgBricksTreeWriterException('Planned before-tree SHA-256 does not match its exact tree.');
            }
            if (! hash_equals($document['after_sha256'], self::treeSha256($elements))) {
                throw new VgBricksTreeWriterException('Planned after-tree SHA-256 does not match its exact tree.');
            }

            $document['allowed_changed_ids'] = self::validateIdList($document['allowed_changed_ids'] ?? null, 'allowed_changed_ids');
            $document['allowed_added_ids'] = self::validateIdList($document['allowed_added_ids'] ?? null, 'allowed_added_ids');
            if (array_intersect($document['allowed_changed_ids'], $document['allowed_added_ids']) !== []) {
                throw new VgBricksTreeWriterException('Changed and added element ID lists must be disjoint.');
            }
            self::assertMinimalChange($beforeElements, $elements, $document);

            $documents[$postId] = $document;
        }

        ksort($documents, SORT_NUMERIC);
        if (array_keys($documents) !== [933, 1733]) {
            throw new VgBricksTreeWriterException('Plan must contain exactly page 933 and template 1733.');
        }

        return $documents;
    }

    /** @return 'vgn5b'|'vgn86' */
    public static function planProfile(array $plan): string
    {
        if (! array_key_exists('profile', $plan)) {
            return 'vgn5b';
        }
        if (in_array($plan['profile'], [self::VGN86_PROFILE, self::VGN86_REFINEMENT_PROFILE], true)) {
            return 'vgn86';
        }

        throw new VgBricksTreeWriterException('Plan profile is not an approved Bricks writer profile.');
    }

    /**
     * Validate the VGN-86 Single Product 124 profile. The exact added, changed and removed element lists are
     * the only permitted structural change set; protected elements and custom code elements are never permitted.
     *
     * @param array<string,mixed> $plan
     * @return array<int,array<string,mixed>>
     */
    public static function validateTemplatePlan(array $plan): array
    {
        self::assertExactKeys($plan, ['schema_version', 'profile', 'target', 'bricks_version', 'documents'], 'plan');
        if (($plan['schema_version'] ?? null) !== 2
            || ! in_array($plan['profile'] ?? null, [self::VGN86_PROFILE, self::VGN86_REFINEMENT_PROFILE], true)
            || ($plan['target'] ?? null) !== self::TARGET
            || ($plan['bricks_version'] ?? null) !== self::VGN86_BRICKS_VERSION
            || ! is_array($plan['documents'] ?? null)
            || ! array_is_list($plan['documents'])
            || count($plan['documents']) !== 1) {
            throw new VgBricksTreeWriterException('Template plan must bind Bricks 2.5 and exactly Single Product template 124.');
        }

        $document = $plan['documents'][0];
        if (! is_array($document)) {
            throw new VgBricksTreeWriterException('Template document plan must be a JSON object.');
        }
        self::assertExactKeys(
            $document,
            ['post_id', 'post_type', 'template_type', 'before_sha256', 'after_sha256', 'before_elements', 'elements', 'allowed_changed_ids', 'allowed_added_ids', 'allowed_removed_ids'],
            'document'
        );
        if (($document['post_id'] ?? null) !== self::VGN86_TEMPLATE_ID
            || ($document['post_type'] ?? null) !== 'bricks_template'
            || ($document['template_type'] ?? null) !== self::VGN86_TEMPLATE_TYPE) {
            throw new VgBricksTreeWriterException('Template plan does not match the approved Single Product template identity.');
        }

        foreach (['before_sha256', 'after_sha256'] as $digestKey) {
            if (! is_string($document[$digestKey] ?? null) || preg_match('/\A[a-f0-9]{64}\z/', $document[$digestKey]) !== 1) {
                throw new VgBricksTreeWriterException('Template document plan has an invalid tree SHA-256.');
            }
        }

        $beforeElements = $document['before_elements'];
        $elements = $document['elements'];
        if (! is_array($beforeElements) || ! is_array($elements)) {
            throw new VgBricksTreeWriterException('Planned template tree must be an array.');
        }
        self::validateTree($beforeElements, 'planned before tree');
        self::validateTree($elements, 'planned template tree');
        if (! hash_equals($document['before_sha256'], self::treeSha256($beforeElements))) {
            throw new VgBricksTreeWriterException('Planned template before-tree SHA-256 does not match its exact tree.');
        }
        if (! hash_equals($document['after_sha256'], self::treeSha256($elements))) {
            throw new VgBricksTreeWriterException('Planned template after-tree SHA-256 does not match its exact tree.');
        }

        $document['allowed_changed_ids'] = self::validateIdList($document['allowed_changed_ids'], 'allowed_changed_ids');
        $document['allowed_added_ids'] = self::validateIdList($document['allowed_added_ids'], 'allowed_added_ids');
        $document['allowed_removed_ids'] = self::validateIdList($document['allowed_removed_ids'], 'allowed_removed_ids');
        $listed = array_merge($document['allowed_changed_ids'], $document['allowed_added_ids'], $document['allowed_removed_ids']);
        if (count(array_unique($listed)) !== count($listed)) {
            throw new VgBricksTreeWriterException('Changed, added and removed element ID lists must be disjoint.');
        }
        if ($plan['profile'] === self::VGN86_REFINEMENT_PROFILE) {
            self::assertTemplateRefinement($document);
        } else {
            self::assertTemplateChange($beforeElements, $elements, $document);
        }

        return [self::VGN86_TEMPLATE_ID => $document];
    }

    /** The complete tree pins authorize only the reviewed section and relocation, not arbitrary edits. */
    private static function assertTemplateRefinement(array $document): void
    {
        if ($document['before_sha256'] !== self::VGN86_REFINEMENT_BEFORE_SHA256
            || $document['after_sha256'] !== self::VGN86_REFINEMENT_AFTER_SHA256) {
            throw new VgBricksTreeWriterException('Template 124 refinement must match the exact Alpha and Boston before and after trees.');
        }

        $before = self::elementsById($document['before_elements']);
        $after = self::elementsById($document['elements']);
        $changed = [];
        foreach (array_intersect_key($after, $before) as $id => $record) {
            if ($record !== $before[$id]) {
                $changed[] = $record['id'];
            }
        }
        $added = array_column(array_diff_key($after, $before), 'id');
        $removed = array_column(array_diff_key($before, $after), 'id');
        if (self::sortIds($changed) !== self::sortIds($document['allowed_changed_ids'])
            || self::sortIds($added) !== self::sortIds($document['allowed_added_ids'])
            || self::sortIds($removed) !== self::sortIds($document['allowed_removed_ids'])) {
            throw new VgBricksTreeWriterException('Refinement inventory does not match the exact tree changes.');
        }
    }

    /** @param array<string,mixed> $document */
    private static function assertTemplateChange(array $before, array $after, array $document): void
    {
        $beforeById = self::elementsById($before);
        $afterById = self::elementsById($after);

        foreach (self::VGN86_PROTECTED_IDS as $protectedId) {
            if (! isset($beforeById[$protectedId])
                || ! isset($afterById[$protectedId])
                || $afterById[$protectedId] !== $beforeById[$protectedId]) {
                throw new VgBricksTreeWriterException("Planned template tree changes or removes protected element {$protectedId}.");
            }
        }
        if (array_intersect(
            array_merge($document['allowed_changed_ids'], $document['allowed_added_ids'], $document['allowed_removed_ids']),
            self::VGN86_PROTECTED_IDS
        ) !== []) {
            throw new VgBricksTreeWriterException('Template plan lists a protected element as a permitted change.');
        }

        self::assertProtectedPlacement($before, $after);

        $removed = [];
        $changed = [];
        foreach ($beforeById as $element) {
            $id = $element['id'];
            if (! array_key_exists($id, $afterById)) {
                $removed[] = $id;
                continue;
            }

            $afterElement = $afterById[$id];
            $parent = self::parentId($element);
            if ($parent !== self::parentId($afterElement)) {
                throw new VgBricksTreeWriterException("Planned template tree moves or renames existing element {$id}.");
            }
            if ($element['name'] !== $afterElement['name']) {
                // Template 124's legacy stock link occupies the slot immediately after the protected hook.
                // Keep its ID and slot so the protected placement comparison remains unchanged.
                if ($id !== 'd3c637' || $parent !== '38bec3'
                    || $element['name'] !== 'text-link' || $afterElement['name'] !== 'product-stock'
                    || self::childIds($element) !== [] || self::childIds($afterElement) !== []) {
                    throw new VgBricksTreeWriterException("Planned template tree moves or renames existing element {$id}.");
                }
                $beforeSiblings = self::childIds($beforeById[$parent]);
                $afterSiblings = self::childIds($afterById[$parent]);
                $stockIndex = array_search($id, $beforeSiblings, true);
                if ($stockIndex === false || ($beforeSiblings[$stockIndex - 1] ?? null) !== '6ba902'
                    || ($afterSiblings[$stockIndex - 1] ?? null) !== '6ba902'
                    || ($afterSiblings[$stockIndex] ?? null) !== $id) {
                    throw new VgBricksTreeWriterException('Native stock replacement must keep its exact placement after hook 6ba902.');
                }
            }
            if ($element !== $afterElement) {
                $changed[] = $id;
            }
        }

        $added = [];
        foreach ($afterById as $element) {
            $id = $element['id'];
            if (array_key_exists($id, $beforeById)) {
                continue;
            }
            if (self::parentId($element) === 0) {
                throw new VgBricksTreeWriterException('A planned template element must be attached beneath an existing or planned parent.');
            }
            if (! in_array($element['name'], self::VGN86_ADDABLE_NAMES, true)) {
                throw new VgBricksTreeWriterException("Planned template element {$id} uses a non-approved element name.");
            }
            $added[] = $id;
        }

        foreach ($afterById as $element) {
            $id = $element['id'];
            if ($element['name'] === 'code') {
                throw new VgBricksTreeWriterException("Planned template tree contains a custom code element {$id}.");
            }
            if (in_array($id, $added, true)
                && ! in_array(self::parentId($element), array_merge($document['allowed_changed_ids'], $document['allowed_added_ids']), true)) {
                throw new VgBricksTreeWriterException("Planned template element {$id} is attached to an unlisted parent.");
            }
        }

        if (self::sortIds($removed) !== self::sortIds($document['allowed_removed_ids'])
            || self::sortIds($added) !== self::sortIds($document['allowed_added_ids'])
            || self::sortIds($changed) !== self::sortIds($document['allowed_changed_ids'])) {
            throw new VgBricksTreeWriterException('Template tree changes do not match the exact approved element ID lists.');
        }
    }

    /**
     * Protected elements keep their top-level order and their existing neighbours among siblings. New elements may
     * still be added elsewhere in the same parent, but not in a way that moves a protected hook, People section or
     * source Event section relative to the existing content around it.
     */
    private static function assertProtectedPlacement(array $before, array $after): void
    {
        $beforeById = self::elementsById($before);
        $afterById = self::elementsById($after);
        $existingIds = array_column($before, 'id');

        foreach (self::VGN86_PROTECTED_IDS as $protectedId) {
            $parent = self::parentId($beforeById[$protectedId]);
            $beforeGroup = $parent === 0 ? self::rootIds($before) : self::childIds($beforeById[$parent]);
            $afterGroup = $parent === 0 ? self::rootIds($after) : self::childIds($afterById[$parent]);
            if (self::existingNeighbours($beforeGroup, $protectedId, $existingIds)
                !== self::existingNeighbours($afterGroup, $protectedId, $existingIds)) {
                throw new VgBricksTreeWriterException("Planned template tree changes the placement of protected element {$protectedId}.");
            }
        }
    }

    /**
     * @param list<string> $group
     * @param list<string> $existingIds
     * @return array{0:string|null,1:string|null}
     */
    private static function existingNeighbours(array $group, string $id, array $existingIds): array
    {
        $existing = array_values(array_filter(
            $group,
            static fn (string $sibling): bool => in_array($sibling, $existingIds, true)
        ));
        $index = array_search($id, $existing, true);
        if ($index === false) {
            throw new VgBricksTreeWriterException("Protected element {$id} is missing from its sibling group.");
        }

        return [$existing[$index - 1] ?? null, $existing[$index + 1] ?? null];
    }

    /**
     * @param array<string,mixed> $plan
     * @param callable(int):array<string,mixed> $readDocument
     * @param callable(int,array,array<string,mixed>):array $normalizeElements
     * @param callable(int,array,array<string,mixed>):void $saveDocument
     * @param callable(array<string,mixed>):void|null $onCompleted
     * @return list<array<string,mixed>>
     */
    public static function execute(
        array $plan,
        callable $readDocument,
        callable $normalizeElements,
        callable $saveDocument,
        ?callable $onCompleted = null
    ): array {
        return self::executeDocuments(self::validatePlan($plan), $readDocument, $normalizeElements, $saveDocument, $onCompleted);
    }

    /**
     * @param array<string,mixed> $plan
     * @param callable(int):array<string,mixed> $readDocument
     * @param callable(int,array,array<string,mixed>):array $normalizeElements
     * @param callable(int,array,array<string,mixed>):void $saveDocument
     * @param callable(array<string,mixed>):void|null $onCompleted
     * @return list<array<string,mixed>>
     */
    public static function executeTemplatePlan(
        array $plan,
        callable $readDocument,
        callable $normalizeElements,
        callable $saveDocument,
        ?callable $onCompleted = null
    ): array {
        return self::executeDocuments(self::validateTemplatePlan($plan), $readDocument, $normalizeElements, $saveDocument, $onCompleted);
    }

    /**
     * @param array<int,array<string,mixed>> $documents
     * @param callable(int):array<string,mixed> $readDocument
     * @param callable(int,array,array<string,mixed>):array $normalizeElements
     * @param callable(int,array,array<string,mixed>):void $saveDocument
     * @param callable(array<string,mixed>):void|null $onCompleted
     * @return list<array<string,mixed>>
     */
    private static function executeDocuments(
        array $documents,
        callable $readDocument,
        callable $normalizeElements,
        callable $saveDocument,
        ?callable $onCompleted
    ): array {
        $prepared = [];

        // Refuse the whole operation before the first write if either before-image or sanitizer result differs.
        foreach ($documents as $postId => $document) {
            $current = $readDocument($postId);
            self::assertDocumentIdentity($current, $postId, $document);
            self::assertTreeDigest($current['elements'] ?? null, $document['before_sha256'], 'before-image');
            if ($current['elements'] !== $document['before_elements']) {
                throw new VgBricksTreeWriterException("Live Bricks before-image does not exactly match the reviewed tree for target {$postId}.");
            }
            $normalized = $normalizeElements($postId, $document['elements'], $current);
            if (! is_array($normalized) || $normalized !== $document['elements']) {
                throw new VgBricksTreeWriterException("Bricks sanitizer changed the planned tree for target {$postId}.");
            }

            $prepared[$postId] = ['document' => $document, 'before' => $current];
        }

        $completed = [];
        foreach ($prepared as $postId => $entry) {
            $document = $entry['document'];
            $latest = $readDocument($postId);
            self::assertDocumentIdentity($latest, $postId, $document);
            self::assertTreeDigest($latest['elements'] ?? null, $document['before_sha256'], 'just-in-time before-image');
            if ($latest['elements'] !== $document['before_elements']) {
                throw new VgBricksTreeWriterException("Live Bricks tree changed before save for target {$postId}.");
            }

            if ($document['before_elements'] === $document['elements']) {
                $record = [
                    'post_id' => $postId,
                    'before_sha256' => $document['before_sha256'],
                    'after_sha256' => $document['after_sha256'],
                    'element_count' => self::treeNodeCount($latest['elements']),
                    'status' => 'verified_unchanged',
                ];
                $completed[] = $record;
                if ($onCompleted !== null) {
                    $onCompleted($record);
                }
                continue;
            }

            $saveDocument($postId, $document['elements'], $document);

            $after = $readDocument($postId);
            self::assertDocumentIdentity($after, $postId, $document);
            if (! is_array($after['elements'] ?? null)
                || $after['elements'] !== $document['elements']
                || ! hash_equals($document['after_sha256'], self::treeSha256($after['elements']))) {
                throw new VgBricksTreeWriterException("Persisted Bricks tree does not exactly match the planned tree for target {$postId}.");
            }

            $record = [
                'post_id' => $postId,
                'before_sha256' => $document['before_sha256'],
                'after_sha256' => $document['after_sha256'],
                'element_count' => self::treeNodeCount($after['elements']),
                'status' => 'verified',
            ];
            $completed[] = $record;
            if ($onCompleted !== null) {
                $onCompleted($record);
            }
        }

        return $completed;
    }

    /** @param array<string,mixed> $document */
    private static function assertDocumentIdentity(array $actual, int $postId, array $document): void
    {
        if (($actual['post_id'] ?? null) !== $postId
            || ($actual['post_type'] ?? null) !== $document['post_type']
            || ($actual['template_type'] ?? null) !== $document['template_type']) {
            throw new VgBricksTreeWriterException("Bricks target identity changed for post {$postId}.");
        }
        if (! is_array($actual['elements'] ?? null)) {
            throw new VgBricksTreeWriterException("Bricks content tree is unavailable for post {$postId}.");
        }
    }

    private static function assertTreeDigest(mixed $tree, string $expected, string $stage): void
    {
        if (! is_array($tree) || ! hash_equals($expected, self::treeSha256($tree))) {
            throw new VgBricksTreeWriterException("Bricks {$stage} changed or mismatched.");
        }
    }

    /** @param array<string,mixed> $document */
    private static function assertMinimalChange(array $before, array $after, array $document): void
    {
        $beforeById = self::elementsById($before);
        $afterById = self::elementsById($after);
        $beforeOrder = array_column($before, 'id');
        $afterExistingOrder = array_values(array_filter(
            array_column($after, 'id'),
            static fn (string $id): bool => array_key_exists($id, $beforeById)
        ));
        if ($afterExistingOrder !== $beforeOrder) {
            throw new VgBricksTreeWriterException('Planned Bricks tree reorders existing flat element records.');
        }

        $beforeRoots = self::rootIds($before);
        $afterRoots = self::rootIds($after);
        $afterExistingRoots = array_values(array_filter(
            $afterRoots,
            static fn (string $id): bool => array_key_exists($id, $beforeById)
        ));
        if ($afterExistingRoots !== $beforeRoots || count($afterRoots) !== count($beforeRoots)) {
            throw new VgBricksTreeWriterException('Planned Bricks tree changes or adds top-level content.');
        }

        $changed = [];
        $added = [];
        foreach ($beforeById as $element) {
            $id = $element['id'];
            if (! array_key_exists($id, $afterById)) {
                throw new VgBricksTreeWriterException('Planned Bricks tree deletes existing content.');
            }

            $afterElement = $afterById[$id];
            $beforeParent = self::parentId($element);
            $afterParent = self::parentId($afterElement);
            if ($beforeParent !== $afterParent) {
                throw new VgBricksTreeWriterException("Planned Bricks tree reparents existing element {$id}.");
            }

            $beforeWithoutChildren = $element;
            $afterWithoutChildren = $afterElement;
            unset($beforeWithoutChildren['children'], $afterWithoutChildren['children']);
            if ($beforeWithoutChildren !== $afterWithoutChildren) {
                throw new VgBricksTreeWriterException("Planned Bricks tree changes existing element {$id} outside its child references.");
            }

            $beforeChildren = self::childIds($element);
            $afterChildren = self::childIds($afterElement);
            if (! self::isSubsequence($beforeChildren, $afterChildren)) {
                throw new VgBricksTreeWriterException("Planned Bricks tree removes or reorders children of existing element {$id}.");
            }
            foreach ($afterChildren as $childId) {
                if (! in_array($childId, $beforeChildren, true) && array_key_exists($childId, $beforeById)) {
                    throw new VgBricksTreeWriterException("Planned Bricks tree adds an existing element as a child of {$id}.");
                }
            }

            if ($element !== $afterElement) {
                $changed[] = $id;
            }
        }

        foreach ($afterById as $element) {
            $id = $element['id'];
            if (array_key_exists($id, $beforeById)) {
                continue;
            }
            if (self::parentId($element) === 0) {
                throw new VgBricksTreeWriterException('A planned new Bricks element must be attached beneath an existing parent.');
            }
            $added[] = $id;
        }

        $changed = self::sortIds($changed);
        $added = self::sortIds($added);
        $allowedChanged = self::sortIds($document['allowed_changed_ids']);
        $allowedAdded = self::sortIds($document['allowed_added_ids']);
        if ($changed !== $allowedChanged || $added !== $allowedAdded) {
            throw new VgBricksTreeWriterException('Bricks tree changes do not match the exact approved element ID lists.');
        }
    }

    /** @return array<string,array<string,mixed>> */
    private static function elementsById(array $tree): array
    {
        $elements = [];
        foreach ($tree as $element) {
            $elements[$element['id']] = $element;
        }
        return $elements;
    }

    /** @return list<string> */
    private static function rootIds(array $tree): array
    {
        $roots = [];
        foreach ($tree as $element) {
            if (self::parentId($element) === 0) {
                $roots[] = $element['id'];
            }
        }
        return $roots;
    }

    private static function parentId(array $element): string|int
    {
        return $element['parent'];
    }

    /** @return list<string> */
    private static function childIds(array $element): array
    {
        return $element['children'] ?? [];
    }

    /** @param list<string> $needle
     *  @param list<string> $haystack
     */
    private static function isSubsequence(array $needle, array $haystack): bool
    {
        $needleIndex = 0;
        foreach ($haystack as $value) {
            if (($needle[$needleIndex] ?? null) === $value) {
                $needleIndex++;
            }
        }

        return $needleIndex === count($needle);
    }

    /** @return list<string> */
    private static function validateIdList(mixed $value, string $name): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new VgBricksTreeWriterException("{$name} must be a list of Bricks element IDs.");
        }

        // Keep the original strings: PHP array keys would turn numeric-looking IDs into integers.
        $ids = [];
        $seen = [];
        foreach ($value as $id) {
            if (! is_string($id) || preg_match('/\A[a-zA-Z0-9]{6,32}\z/', $id) !== 1 || isset($seen[$id])) {
                throw new VgBricksTreeWriterException("{$name} contains an invalid or duplicate Bricks element ID.");
            }
            $seen[$id] = true;
            $ids[] = $id;
        }

        return $ids;
    }

    private static function validateTree(array $tree, string $description): void
    {
        if (! array_is_list($tree) || $tree === [] || count($tree) > self::MAX_TREE_NODES) {
            throw new VgBricksTreeWriterException("{$description} must be a non-empty flat Bricks element list within the node limit.");
        }

        $elements = [];
        foreach ($tree as $element) {
            if (! is_array($element)
                || ! is_string($element['id'] ?? null)
                || preg_match('/\A[a-zA-Z0-9]{6,32}\z/', $element['id']) !== 1
                || isset($elements[$element['id']])
                || ! is_string($element['name'] ?? null)
                || $element['name'] === ''
                || ! is_array($element['settings'] ?? null)
                || ! array_key_exists('parent', $element)) {
                throw new VgBricksTreeWriterException("{$description} contains an invalid flat Bricks element or duplicate ID.");
            }

            $parent = $element['parent'];
            if ($parent !== 0 && (! is_string($parent) || preg_match('/\A[a-zA-Z0-9]{6,32}\z/', $parent) !== 1)) {
                throw new VgBricksTreeWriterException("{$description} contains an invalid parent reference.");
            }

            $children = $element['children'] ?? [];
            if (! is_array($children) || ! array_is_list($children)) {
                throw new VgBricksTreeWriterException("{$description} contains an invalid child-ID list.");
            }
            $seenChildren = [];
            foreach ($children as $childId) {
                if (! is_string($childId)
                    || preg_match('/\A[a-zA-Z0-9]{6,32}\z/', $childId) !== 1
                    || isset($seenChildren[$childId])) {
                    throw new VgBricksTreeWriterException("{$description} contains a nested, invalid, or duplicate child reference.");
                }
                $seenChildren[$childId] = true;
            }

            $elements[$element['id']] = $element;
        }

        $rootIds = [];
        foreach ($elements as $element) {
            $id = $element['id'];
            $parentId = self::parentId($element);
            if ($parentId === 0) {
                $rootIds[] = $id;
            } elseif (! isset($elements[$parentId])) {
                throw new VgBricksTreeWriterException("{$description} has a missing parent reference for element {$id}.");
            } elseif (! in_array($id, self::childIds($elements[$parentId]), true)) {
                throw new VgBricksTreeWriterException("{$description} has an inconsistent parent/child reference for element {$id}.");
            }

            foreach (self::childIds($element) as $childId) {
                if (! isset($elements[$childId])) {
                    throw new VgBricksTreeWriterException("{$description} has a dangling child reference from element {$id}.");
                }
                if (self::parentId($elements[$childId]) !== $id) {
                    throw new VgBricksTreeWriterException("{$description} has an inconsistent child/parent reference for element {$childId}.");
                }
            }
        }

        if ($rootIds === []) {
            throw new VgBricksTreeWriterException("{$description} has no root elements.");
        }

        $state = [];
        $visitParent = static function (string $id, int $depth = 1) use (&$visitParent, &$state, $elements, $description): void {
            if ($depth > self::MAX_TREE_DEPTH) {
                throw new VgBricksTreeWriterException("{$description} exceeds the Bricks parent-depth limit.");
            }
            if (($state[$id] ?? 0) === 1) {
                throw new VgBricksTreeWriterException("{$description} contains a parent cycle.");
            }
            if (($state[$id] ?? 0) === 2) {
                return;
            }

            $state[$id] = 1;
            $parentId = self::parentId($elements[$id]);
            if ($parentId !== 0) {
                $visitParent($parentId, $depth + 1);
            }
            $state[$id] = 2;
        };

        foreach ($elements as $element) {
            $visitParent($element['id']);
        }

        $reachable = [];
        $visitChildren = static function (string $id) use (&$visitChildren, &$reachable, $elements): void {
            if (isset($reachable[$id])) {
                return;
            }
            $reachable[$id] = true;
            foreach (self::childIds($elements[$id]) as $childId) {
                $visitChildren($childId);
            }
        };
        foreach ($rootIds as $rootId) {
            $visitChildren($rootId);
        }
        if (count($reachable) !== count($elements)) {
            throw new VgBricksTreeWriterException("{$description} contains orphaned elements.");
        }
    }

    private static function treeNodeCount(array $tree): int
    {
        return count($tree);
    }

    /** @param list<string> $ids
     *  @return list<string>
     */
    private static function sortIds(array $ids): array
    {
        sort($ids, SORT_STRING);
        return $ids;
    }

    /** @param array<string,mixed> $value
     *  @param list<string> $expected
     */
    private static function assertExactKeys(array $value, array $expected, string $description): void
    {
        $actual = array_keys($value);
        sort($actual, SORT_STRING);
        sort($expected, SORT_STRING);
        if ($actual !== $expected) {
            throw new VgBricksTreeWriterException("{$description} has unexpected or missing fields.");
        }
    }
}
