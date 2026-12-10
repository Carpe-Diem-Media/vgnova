<?php
declare(strict_types=1);

require_once __DIR__ . '/../../runtime-tools/bricks-tree-writer.php';

function vg_bricks_tree_writer_test(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function vg_bricks_tree_writer_expect_failure(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (VgBricksTreeWriterException) {
        return;
    }

    throw new RuntimeException($message);
}

function vg_bricks_tree_writer_expect_message(callable $callback, string $fragment, string $message): void
{
    try {
        $callback();
    } catch (VgBricksTreeWriterException $error) {
        if (str_contains($error->getMessage(), $fragment)) {
            return;
        }

        throw new RuntimeException("{$message} Unexpected message: {$error->getMessage()}");
    }

    throw new RuntimeException($message);
}

function vg_bricks_tree_writer_fixtures(): array
{
    $before = [
        1733 => [
            ['id' => 'course1', 'name' => 'section', 'parent' => 0, 'children' => ['member1', 'controls1'], 'settings' => ['class' => 'course']],
            ['id' => 'member1', 'name' => 'block', 'parent' => 'course1', 'children' => [], 'settings' => ['label' => 'Existing membership']],
            ['id' => 'controls1', 'name' => 'div', 'parent' => 'course1', 'children' => [], 'settings' => ['label' => 'Existing controls']],
        ],
        933 => [
            ['id' => 'friend1', 'name' => 'section', 'parent' => 0, 'children' => ['tiers01', 'buttons1'], 'settings' => ['class' => 'friend']],
            ['id' => 'tiers01', 'name' => 'block', 'parent' => 'friend1', 'children' => [], 'settings' => ['label' => 'Existing tiers']],
            ['id' => 'buttons1', 'name' => 'div', 'parent' => 'friend1', 'children' => [], 'settings' => ['label' => 'Existing buttons']],
        ],
    ];

    $after = $before;
    $after[1733][0]['children'][] = 'start01';
    array_splice($after[1733], 2, 0, [[
        'id' => 'start01',
        'name' => 'form',
        'parent' => 'course1',
        'children' => [],
        'settings' => ['action' => ['vgpc_journey_intent']],
    ]]);
    $after[933][0]['children'][] = 'remind1';
    $after[933][] = [
        'id' => 'remind1',
        'name' => 'block',
        'parent' => 'friend1',
        'children' => [],
        'settings' => ['label' => 'Course reminder'],
    ];

    return [$before, $after];
}

function vg_bricks_tree_writer_plan(array $before, array $after, array $overrides = []): array
{
    $defaults = [
        1733 => ['changed' => ['course1'], 'added' => ['start01']],
        933 => ['changed' => ['friend1'], 'added' => ['remind1']],
    ];
    $documents = [];

    foreach ([1733, 933] as $postId) {
        $scope = $overrides[$postId] ?? $defaults[$postId];
        $documents[] = [
            'post_id' => $postId,
            'post_type' => $postId === 1733 ? 'bricks_template' : 'page',
            'template_type' => $postId === 1733 ? 'content' : null,
            'before_sha256' => VgBricksTreeWriter::treeSha256($before[$postId]),
            'after_sha256' => VgBricksTreeWriter::treeSha256($after[$postId]),
            'before_elements' => $before[$postId],
            'allowed_changed_ids' => $scope['changed'],
            'allowed_added_ids' => $scope['added'],
            'elements' => $after[$postId],
        ];
    }

    return [
        'schema_version' => 1,
        'target' => 'vgnova-local-10039',
        'bricks_version' => '2.4.5',
        'documents' => $documents,
    ];
}

function vg_bricks_tree_writer_state(array $before): array
{
    return [
        1733 => ['post_id' => 1733, 'post_type' => 'bricks_template', 'template_type' => 'content', 'elements' => $before[1733]],
        933 => ['post_id' => 933, 'post_type' => 'page', 'template_type' => null, 'elements' => $before[933]],
    ];
}

function &vg_bricks_tree_writer_document(array &$plan, int $postId): array
{
    foreach ($plan['documents'] as $index => $document) {
        if (($document['post_id'] ?? null) === $postId) {
            return $plan['documents'][$index];
        }
    }

    throw new RuntimeException("Test plan has no document for target {$postId}.");
}

function vg_bricks_tree_writer_refresh_digests(array &$plan): void
{
    foreach ($plan['documents'] as &$document) {
        $document['before_sha256'] = VgBricksTreeWriter::treeSha256($document['before_elements']);
        $document['after_sha256'] = VgBricksTreeWriter::treeSha256($document['elements']);
    }
    unset($document);
}

function vg_bricks_tree_writer_by_id(array $elements): array
{
    $byId = [];
    foreach ($elements as $element) {
        $byId[$element['id']] = $element;
    }

    return $byId;
}

$tests = 0;
$test = static function (string $name, callable $callback) use (&$tests): void {
    $callback();
    $tests++;
    echo "PASS {$name}\n";
};

$test('flat Bricks plans validate only the two approved targets', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $documents = VgBricksTreeWriter::validatePlan($plan);
    vg_bricks_tree_writer_test(array_keys($documents) === [933, 1733], 'Plan targets were not normalized to the allow-listed order.');
    vg_bricks_tree_writer_test(count($documents[933]['elements']) === 4, 'Page 933 fixture is not a flat four-record element list.');
    vg_bricks_tree_writer_test($documents[1733]['elements'][2]['parent'] === 'course1', 'New Course form is not a child of its planned parent.');
    vg_bricks_tree_writer_test($documents[1733]['elements'][0]['children'] === ['member1', 'controls1', 'start01'], 'Course parent child references are not flat element IDs.');

    $plan['documents'][1]['post_id'] = 934;
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validatePlan($plan),
        'A non-allow-listed post ID passed plan validation.'
    );

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $plan['documents'][0]['template_type'] = 'header';
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validatePlan($plan),
        'A header template was accepted for a Course content-tree save.'
    );
});

$test('private plans require owner-only permissions and the reviewed file digest', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $path = sys_get_temp_dir() . '/vg-bricks-plan-' . bin2hex(random_bytes(6)) . '.json';
    $contents = json_encode($plan, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    try {
        file_put_contents($path, $contents);
        chmod($path, 0600);
        $loaded = VgBricksTreeWriter::loadPrivatePlan($path, hash('sha256', $contents));
        vg_bricks_tree_writer_test($loaded === $plan, 'Private plan did not load without changing its exact data.');
        vg_bricks_tree_writer_expect_failure(
            static fn () => VgBricksTreeWriter::loadPrivatePlan($path, str_repeat('0', 64)),
            'A mismatched reviewed plan digest was accepted.'
        );
        chmod($path, 0644);
        vg_bricks_tree_writer_expect_failure(
            static fn () => VgBricksTreeWriter::loadPrivatePlan($path, hash('sha256', $contents)),
            'A group/world-readable plan was accepted.'
        );
    } finally {
        if (is_file($path) && ! is_link($path)) {
            chmod($path, 0600);
            unlink($path);
        }
    }
});

$test('explicit native child additions preserve all existing records and verify both readbacks', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $state = vg_bricks_tree_writer_state($before);
    $writes = [];
    $completed = [];

    $result = VgBricksTreeWriter::execute(
        $plan,
        static function (int $id) use (&$state): array { return $state[$id]; },
        static fn (int $id, array $candidate): array => $candidate,
        static function (int $id, array $candidate) use (&$state, &$writes): void {
            $writes[] = $id;
            $state[$id]['elements'] = $candidate;
        },
        static function (array $record) use (&$completed): void { $completed[] = $record; }
    );

    vg_bricks_tree_writer_test($writes === [933, 1733], 'Writer did not apply both approved child additions in allow-listed order.');
    vg_bricks_tree_writer_test(count($completed) === 2 && $result === $completed, 'Verified completion records were not emitted for both documents.');
    foreach ([933, 1733] as $postId) {
        vg_bricks_tree_writer_test($state[$postId]['elements'] === $after[$postId], "Persisted target {$postId} differs from the complete planned tree.");
        $beforeById = vg_bricks_tree_writer_by_id($before[$postId]);
        $afterById = vg_bricks_tree_writer_by_id($state[$postId]['elements']);
        foreach ($beforeById as $id => $element) {
            if ($id === ($postId === 933 ? 'friend1' : 'course1')) {
                unset($element['children'], $afterById[$id]['children']);
            }
            vg_bricks_tree_writer_test($afterById[$id] === $element, "Existing element {$id} changed outside its approved child references.");
        }
    }
});

$test('unchanged document is verified without a native save', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $after[1733] = $before[1733];
    $plan = vg_bricks_tree_writer_plan($before, $after, [1733 => ['changed' => [], 'added' => []]]);
    $state = vg_bricks_tree_writer_state($before);
    $writes = [];
    $result = VgBricksTreeWriter::execute(
        $plan,
        static function (int $id) use (&$state): array { return $state[$id]; },
        static fn (int $id, array $candidate): array => $candidate,
        static function (int $id, array $candidate) use (&$state, &$writes): void {
            $writes[] = $id;
            $state[$id]['elements'] = $candidate;
        }
    );
    vg_bricks_tree_writer_test($writes === [933], 'An unchanged document was sent to the native save handler.');
    vg_bricks_tree_writer_test($result[1]['status'] === 'verified_unchanged', 'Unchanged document was not recorded as verified unchanged.');
});

$test('unchanged document still rejects a just-in-time edit', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $after[1733] = $before[1733];
    $plan = vg_bricks_tree_writer_plan($before, $after, [1733 => ['changed' => [], 'added' => []]]);
    $state = vg_bricks_tree_writer_state($before);
    $reads = [];
    $writes = [];
    $completed = [];
    vg_bricks_tree_writer_expect_failure(static function () use ($plan, &$state, &$reads, &$writes, &$completed): void {
        VgBricksTreeWriter::execute(
            $plan,
            static function (int $id) use (&$state, &$reads): array {
                $reads[$id] = ($reads[$id] ?? 0) + 1;
                if ($id === 1733 && $reads[$id] === 2) {
                    $state[$id]['elements'][0]['settings']['class'] = 'concurrent-edit';
                }
                return $state[$id];
            },
            static fn (int $id, array $candidate): array => $candidate,
            static function (int $id, array $candidate) use (&$state, &$writes): void {
                $writes[] = $id;
                $state[$id]['elements'] = $candidate;
            },
            static function (array $record) use (&$completed): void { $completed[] = $record; }
        );
    }, 'An unchanged document with a concurrent edit was accepted.');
    vg_bricks_tree_writer_test($writes === [933], 'The unchanged template was saved.');
    vg_bricks_tree_writer_test(count($completed) === 1 && $completed[0]['post_id'] === 933, 'Partial completion was not preserved.');
});

$test('stale target before-image prevents every write', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $state = vg_bricks_tree_writer_state($before);
    $state[1733]['elements'][0]['settings']['class'] = 'concurrent-edit';
    $writes = [];

    vg_bricks_tree_writer_expect_failure(
        static function () use ($plan, &$state, &$writes): void {
            VgBricksTreeWriter::execute(
                $plan,
                static function (int $id) use (&$state): array { return $state[$id]; },
                static fn (int $id, array $candidate): array => $candidate,
                static function (int $id, array $candidate) use (&$writes): void { $writes[] = $id; }
            );
        },
        'A stale before-image was not rejected.'
    );
    vg_bricks_tree_writer_test($writes === [], 'A target was written before all before-images passed.');
});

$test('unapproved deletion of an existing flat element is rejected', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][0]['children'] = ['member1', 'start01'];
    $document['elements'] = array_values(array_filter(
        $document['elements'],
        static fn (array $element): bool => $element['id'] !== 'controls1'
    ));
    vg_bricks_tree_writer_refresh_digests($plan);
    $writes = [];

    vg_bricks_tree_writer_expect_failure(
        static function () use ($plan, $before, &$writes): void {
            VgBricksTreeWriter::execute(
                $plan,
                static fn (int $id): array => vg_bricks_tree_writer_state($before)[$id],
                static fn (int $id, array $candidate): array => $candidate,
                static function (int $id, array $candidate) use (&$writes): void { $writes[] = $id; }
            );
        },
        'Deleting an existing Bricks element passed the exact-change guard.'
    );
    vg_bricks_tree_writer_test($writes === [], 'Writer attempted a save after an unapproved deletion.');
});

$test('existing element settings cannot change under a child-addition plan', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][1]['settings']['label'] = 'Changed existing membership';
    $document['allowed_changed_ids'][] = 'member1';
    vg_bricks_tree_writer_refresh_digests($plan);

    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validatePlan($plan),
        'A plan that changes existing Bricks settings passed validation.'
    );
});

$test('existing element reparenting is rejected even when the plan lists its changed IDs', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $overrides = [
        1733 => ['changed' => ['course1'], 'added' => ['start01']],
        933 => ['changed' => ['buttons1', 'friend1', 'tiers01'], 'added' => ['remind1']],
    ];
    $plan = vg_bricks_tree_writer_plan($before, $after, $overrides);
    $document =& vg_bricks_tree_writer_document($plan, 933);
    $document['elements'][0]['children'] = ['tiers01', 'remind1'];
    $document['elements'][1]['children'] = ['buttons1'];
    $document['elements'][2]['parent'] = 'tiers01';
    vg_bricks_tree_writer_refresh_digests($plan);

    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validatePlan($plan),
        'Reparenting an existing Bricks element passed validation.'
    );
});

$test('reordering existing records or child references is rejected', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 933);
    $document['elements'] = [$document['elements'][0], $document['elements'][2], $document['elements'][1], $document['elements'][3]];
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::execute(
            $plan,
            static fn (int $id): array => vg_bricks_tree_writer_state($before)[$id],
            static fn (int $id, array $candidate): array => $candidate,
            static function (int $id, array $candidate): void {}
        ),
        'Reordering existing flat element records passed validation.'
    );

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][0]['children'] = ['controls1', 'start01', 'member1'];
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validatePlan($plan),
        'Reordering existing child references passed validation.'
    );
});

$test('duplicate IDs, dangling references, wrong parents, orphans and cycles are rejected', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][] = $document['elements'][1];
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validatePlan($plan), 'Duplicate Bricks element IDs were accepted.');

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][0]['children'][] = 'missing1';
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validatePlan($plan), 'A dangling child reference was accepted.');

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][0]['children'][0] = ['id' => 'member1'];
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validatePlan($plan), 'A nested child object was accepted in the flat element list.');

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][0]['children'][] = 'member1';
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validatePlan($plan), 'Duplicate child ID references were accepted.');

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][2]['parent'] = 'missing1';
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validatePlan($plan), 'A missing parent reference was accepted.');

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][2]['parent'] = 'member1';
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validatePlan($plan), 'An inconsistent parent-child reference was accepted.');

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][0]['parent'] = 'member1';
    $document['elements'][1]['children'][] = 'course1';
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validatePlan($plan), 'A parent cycle was accepted.');

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 933);
    $document['elements'][] = [
        'id' => 'rootnew',
        'name' => 'section',
        'parent' => 0,
        'children' => [],
        'settings' => [],
    ];
    $document['allowed_added_ids'][] = 'rootnew';
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validatePlan($plan), 'A new root element was accepted in a child-addition plan.');

    $plan = vg_bricks_tree_writer_plan($before, $after);
    $document =& vg_bricks_tree_writer_document($plan, 1733);
    $document['elements'][0]['children'] = ['member1'];
    vg_bricks_tree_writer_refresh_digests($plan);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validatePlan($plan), 'An element with a parent but no parent child-reference was accepted.');
});

$test('sanitizer changes are detected before any write', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $state = vg_bricks_tree_writer_state($before);
    $writes = [];

    vg_bricks_tree_writer_expect_failure(
        static function () use ($plan, &$state, &$writes): void {
            VgBricksTreeWriter::execute(
                $plan,
                static function (int $id) use (&$state): array { return $state[$id]; },
                static function (int $id, array $candidate): array {
                    if ($id === 933) {
                        $candidate[0]['settings']['sanitizer_changed'] = true;
                    }
                    return $candidate;
                },
                static function (int $id, array $candidate) use (&$writes): void { $writes[] = $id; }
            );
        },
        'A non-identical sanitized tree was not rejected during preflight.'
    );
    vg_bricks_tree_writer_test($writes === [], 'A target was written after sanitization changed the candidate.');
});

$test('a just-in-time concurrent edit prevents the second target save', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $state = vg_bricks_tree_writer_state($before);
    $reads = [];
    $writes = [];
    $completed = [];

    vg_bricks_tree_writer_expect_failure(
        static function () use ($plan, &$state, &$reads, &$writes, &$completed): void {
            VgBricksTreeWriter::execute(
                $plan,
                static function (int $id) use (&$state, &$reads): array {
                    $reads[$id] = ($reads[$id] ?? 0) + 1;
                    if ($id === 1733 && $reads[$id] === 2) {
                        $state[$id]['elements'][0]['settings']['class'] = 'concurrent-edit';
                    }
                    return $state[$id];
                },
                static fn (int $id, array $candidate): array => $candidate,
                static function (int $id, array $candidate) use (&$state, &$writes): void {
                    $writes[] = $id;
                    $state[$id]['elements'] = $candidate;
                },
                static function (array $record) use (&$completed): void { $completed[] = $record; }
            );
        },
        'A just-in-time concurrent edit was not rejected.'
    );
    vg_bricks_tree_writer_test($writes === [933], 'Writer attempted the second save after its just-in-time before-image changed.');
    vg_bricks_tree_writer_test(count($completed) === 1 && $completed[0]['post_id'] === 933, 'The verified partial completion was not preserved.');
});

$test('post-save readback must match the complete flat plan', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $state = vg_bricks_tree_writer_state($before);

    vg_bricks_tree_writer_expect_failure(
        static function () use ($plan, &$state): void {
            VgBricksTreeWriter::execute(
                $plan,
                static function (int $id) use (&$state): array { return $state[$id]; },
                static fn (int $id, array $candidate): array => $candidate,
                static function (int $id, array $candidate) use (&$state): void {
                    $state[$id]['elements'] = $candidate;
                    if ($id === 933) {
                        $state[$id]['elements'][1]['settings']['label'] = 'readback mismatch';
                    }
                }
            );
        },
        'A non-identical persisted Bricks element list passed readback verification.'
    );
});

$test('a failed second save preserves the verified first completion and stops', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $plan = vg_bricks_tree_writer_plan($before, $after);
    $state = vg_bricks_tree_writer_state($before);
    $writes = [];
    $completed = [];

    vg_bricks_tree_writer_expect_failure(
        static function () use ($plan, &$state, &$writes, &$completed): void {
            VgBricksTreeWriter::execute(
                $plan,
                static function (int $id) use (&$state): array { return $state[$id]; },
                static fn (int $id, array $candidate): array => $candidate,
                static function (int $id, array $candidate) use (&$state, &$writes): void {
                    $writes[] = $id;
                    if ($id === 1733) {
                        throw new VgBricksTreeWriterException('Simulated second save failure.');
                    }
                    $state[$id]['elements'] = $candidate;
                },
                static function (array $record) use (&$completed): void { $completed[] = $record; }
            );
        },
        'A simulated second-save failure was not returned.'
    );

    vg_bricks_tree_writer_test($writes === [933, 1733], 'Writer retried or changed the write order after a failed save.');
    vg_bricks_tree_writer_test(count($completed) === 1 && $completed[0]['post_id'] === 933, 'Partial completion record was not retained after the second save failed.');
    vg_bricks_tree_writer_test($state[933]['elements'] === $after[933], 'First target was not saved before the simulated second-save failure.');
    vg_bricks_tree_writer_test($state[1733]['elements'] === $before[1733], 'Failed second target changed its persisted tree.');
});

function vg_bricks_tree_writer_node(string $id, string $name, string|int $parent, array $children = [], array $settings = []): array
{
    return ['id' => $id, 'name' => $name, 'parent' => $parent, 'children' => $children, 'settings' => $settings];
}

function vg_bricks_tree_writer_vgn86_edit(array $tree, string $id, callable $edit): array
{
    return array_map(
        static fn (array $element): array => $element['id'] === $id ? $edit($element) : $element,
        $tree
    );
}

/**
 * Template 124 fixture: all 15 protected VGN-86 hook and Frames IDs, plus a non-protected section that holds
 * the only editable content (own001/own002), a removable code element (c0de01) and an addable product gallery.
 * Root 939456 is all digits, which PHP turns into an integer array key; the validators must compare IDs as strings.
 *
 * @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>}
 */
function vg_bricks_tree_writer_vgn86_fixtures(): array
{
    $before = [
        vg_bricks_tree_writer_node('vgpr00', 'section', 0, ['vgpr01']),
        vg_bricks_tree_writer_node('vgpr01', 'container', 'vgpr00', ['vgpr02', 'vgpr03']),
        vg_bricks_tree_writer_node('vgpr02', 'heading', 'vgpr01', ['a750e3']),
        vg_bricks_tree_writer_node('a750e3', 'text-basic', 'vgpr02', [], ['label' => 'Template Hook']),
        vg_bricks_tree_writer_node('vgpr03', 'block', 'vgpr01', ['vgpr04']),
        vg_bricks_tree_writer_node('vgpr04', 'div', 'vgpr03', ['6ba902']),
        vg_bricks_tree_writer_node('6ba902', 'text-basic', 'vgpr04', [], ['label' => 'Template Hook']),
        vg_bricks_tree_writer_node('vgpr10', 'section', 0, ['vgpr11']),
        vg_bricks_tree_writer_node('vgpr11', 'container', 'vgpr10', ['vgpr12', 'vgpr13']),
        vg_bricks_tree_writer_node('vgpr12', 'heading', 'vgpr11'),
        vg_bricks_tree_writer_node('vgpr13', 'block', 'vgpr11', ['vgpr14']),
        vg_bricks_tree_writer_node('vgpr14', 'div', 'vgpr13', ['be747e']),
        vg_bricks_tree_writer_node('be747e', 'text-basic', 'vgpr14', [], ['label' => 'Template Hook']),
        vg_bricks_tree_writer_node('39992b', 'text-basic', 0, [], ['label' => 'Template Hook']),
        vg_bricks_tree_writer_node('939456', 'container', 0, ['a6755e']),
        vg_bricks_tree_writer_node('a6755e', 'text-basic', '939456', [], ['label' => 'Template Hook']),
        vg_bricks_tree_writer_node('81683c', 'section', 0, ['own001', 'own002', 'c0de01'], ['label' => 'Product content']),
        vg_bricks_tree_writer_node('own001', 'text', '81683c', [], ['text' => 'Editable copy']),
        vg_bricks_tree_writer_node('own002', 'text', '81683c', [], ['text' => 'Editable note']),
        vg_bricks_tree_writer_node('c0de01', 'code', '81683c', [], ['executeCode' => '<?php // legacy']),
    ];

    $after = array_values(array_filter($before, static fn (array $element): bool => $element['id'] !== 'c0de01'));
    $after = vg_bricks_tree_writer_vgn86_edit(
        $after,
        '81683c',
        static fn (array $element): array => array_replace($element, ['children' => ['own001', 'own002', 'prod01']])
    );
    $after[] = vg_bricks_tree_writer_node('prod01', 'product-gallery', '81683c', [], ['label' => 'Product Gallery']);

    return [$before, $after];
}

function vg_bricks_tree_writer_vgn86_plan(array $before, array $after, array $overrides = []): array
{
    $scope = array_merge(
        ['changed' => ['81683c'], 'added' => ['prod01'], 'removed' => ['c0de01']],
        $overrides
    );

    return [
        'schema_version' => 2,
        'profile' => VgBricksTreeWriter::VGN86_PROFILE,
        'target' => 'vgnova-local-10039',
        'bricks_version' => '2.5',
        'documents' => [[
            'post_id' => 124,
            'post_type' => 'bricks_template',
            'template_type' => 'wc_product',
            'before_sha256' => VgBricksTreeWriter::treeSha256($before),
            'after_sha256' => VgBricksTreeWriter::treeSha256($after),
            'before_elements' => $before,
            'elements' => $after,
            'allowed_changed_ids' => $scope['changed'],
            'allowed_added_ids' => $scope['added'],
            'allowed_removed_ids' => $scope['removed'],
        ]],
    ];
}

function vg_bricks_tree_writer_vgn86_state(array $before): array
{
    return [
        124 => ['post_id' => 124, 'post_type' => 'bricks_template', 'template_type' => 'wc_product', 'elements' => $before],
    ];
}

$test('VGN-86 profile selects Bricks 2.5 and validates only template 124', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();
    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after);
    vg_bricks_tree_writer_test(VgBricksTreeWriter::planProfile($plan) === 'vgn86', 'The VGN-86 profile was not selected.');

    [$beforeLegacy, $afterLegacy] = vg_bricks_tree_writer_fixtures();
    vg_bricks_tree_writer_test(
        VgBricksTreeWriter::planProfile(vg_bricks_tree_writer_plan($beforeLegacy, $afterLegacy)) === 'vgn5b',
        'A VGN-5B plan without a profile field was not kept on the VGN-5B contract.'
    );

    $documents = VgBricksTreeWriter::validateTemplatePlan($plan);
    vg_bricks_tree_writer_test(array_keys($documents) === [124], 'VGN-86 plan targets were not limited to template 124.');
    vg_bricks_tree_writer_test(count($documents[124]['elements']) === count($after), 'VGN-86 after-tree was not validated exactly.');
});

$test('VGN-86 profile rejects other versions, profiles, targets and document identities', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();

    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after);
    $plan['bricks_version'] = '2.4.5';
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validateTemplatePlan($plan), 'A non-2.5 plan passed the VGN-86 profile.');

    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after);
    $plan['profile'] = 'unreviewed-profile';
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::planProfile($plan), 'An unreviewed profile was accepted.');

    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after);
    $plan['documents'][0]['post_id'] = 933;
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validateTemplatePlan($plan), 'A non-124 target passed the VGN-86 profile.');

    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after);
    $plan['documents'][0]['template_type'] = 'content';
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validateTemplatePlan($plan), 'A wrong template type passed the VGN-86 profile.');

    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after);
    $plan['schema_version'] = 1;
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validateTemplatePlan($plan), 'A schema-1 plan passed the VGN-86 profile.');
});

$test('VGN-86 tree digests must match the exact reviewed before and after trees', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();

    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after);
    $plan['documents'][0]['after_sha256'] = str_repeat('0', 64);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validateTemplatePlan($plan), 'A stale after-tree digest passed.');

    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after);
    $plan['documents'][0]['before_sha256'] = str_repeat('f', 64);
    vg_bricks_tree_writer_expect_failure(static fn () => VgBricksTreeWriter::validateTemplatePlan($plan), 'A stale before-tree digest passed.');
});

$test('VGN-86 protected hook and Frames elements cannot change, move, be removed or be listed', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();

    $tampered = vg_bricks_tree_writer_vgn86_edit($after, 'vgpr02', static fn (array $element): array => array_replace($element, ['settings' => ['label' => 'Changed']]));
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $tampered)),
        'A protected element settings change passed.'
    );

    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $after, ['changed' => ['81683c', 'vgpr02']])),
        'A protected element listed as a permitted change passed.'
    );

    $removedProtected = array_values(array_filter($after, static fn (array $element): bool => $element['id'] !== '39992b'));
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $removedProtected, ['removed' => ['c0de01', '39992b']])),
        'A protected root element removal passed.'
    );
});

$test('VGN-86 changes are limited to the exact approved element sets', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();

    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $after, ['removed' => []])),
        'An unlisted element removal passed.'
    );
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $after, ['added' => []])),
        'An unlisted element addition passed.'
    );
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $after, ['changed' => []])),
        'An unlisted changed parent passed.'
    );
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $after, ['changed' => ['81683c', 'own001']])),
        'A listed but unchanged element passed.'
    );
});

$test('VGN-86 rejects reparenting, renaming, custom code, new roots and unapproved element names', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();

    $reparented = vg_bricks_tree_writer_vgn86_edit($after, 'own001', static fn (array $element): array => array_replace($element, ['children' => ['own002']]));
    $reparented = vg_bricks_tree_writer_vgn86_edit($reparented, '81683c', static fn (array $element): array => array_replace($element, ['children' => ['own001', 'prod01']]));
    $reparented = vg_bricks_tree_writer_vgn86_edit($reparented, 'own002', static fn (array $element): array => array_replace($element, ['parent' => 'own001']));
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $reparented, ['changed' => ['81683c', 'own001']])),
        'A reparented existing element passed.'
    );

    $renamed = vg_bricks_tree_writer_vgn86_edit($after, 'own001', static fn (array $element): array => array_replace($element, ['name' => 'div']));
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $renamed, ['changed' => ['81683c', 'own001']])),
        'A renamed existing element passed.'
    );

    $withCode = vg_bricks_tree_writer_vgn86_edit($after, '81683c', static fn (array $element): array => array_replace($element, ['children' => ['own001', 'own002', 'prod01', 'cod002']]));
    $withCode[] = vg_bricks_tree_writer_node('cod002', 'code', '81683c', [], ['executeCode' => '<?php // new']);
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $withCode, ['added' => ['prod01', 'cod002']])),
        'A new custom code element passed.'
    );

    $withRoot = $after;
    $withRoot[] = vg_bricks_tree_writer_node('hero99', 'section', 0);
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $withRoot, ['added' => ['prod01', 'hero99']])),
        'A new root element passed.'
    );

    $unapprovedName = vg_bricks_tree_writer_vgn86_edit($after, 'prod01', static fn (array $element): array => array_replace($element, ['name' => 'fr-accordion']));
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $unapprovedName)),
        'A non-approved element name passed.'
    );
});

$test('VGN-86 permits only the same-position native replacement of the legacy stock link', static function (): void {
    [$before] = vg_bricks_tree_writer_vgn86_fixtures();
    $before = vg_bricks_tree_writer_vgn86_edit($before, 'vgpr04', static fn (array $element): array => array_replace($element, ['children' => ['38bec3']]));
    $before = vg_bricks_tree_writer_vgn86_edit($before, '6ba902', static fn (array $element): array => array_replace($element, ['parent' => '38bec3']));
    $before[] = vg_bricks_tree_writer_node('38bec3', 'div', 'vgpr04', ['6ba902', 'd3c637']);
    $before[] = vg_bricks_tree_writer_node('d3c637', 'text-link', '38bec3');
    $before = array_values(array_filter($before, static fn (array $element): bool => $element['id'] !== 'c0de01'));
    $before = vg_bricks_tree_writer_vgn86_edit($before, '81683c', static fn (array $element): array => array_replace($element, ['children' => ['own001', 'own002']]));

    $after = vg_bricks_tree_writer_vgn86_edit($before, 'd3c637', static fn (array $element): array => array_replace($element, ['name' => 'product-stock']));
    $scope = ['changed' => ['d3c637'], 'added' => [], 'removed' => []];
    VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $after, $scope));

    // The old neighbour check ignores new IDs. The stock exception must still reject this position change.
    $shifted = vg_bricks_tree_writer_vgn86_edit($after, '38bec3', static fn (array $element): array => array_replace($element, ['children' => ['6ba902', 'extra1', 'd3c637']]));
    $shifted[] = vg_bricks_tree_writer_node('extra1', 'block', '38bec3');
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $shifted, ['changed' => ['38bec3', 'd3c637'], 'added' => ['extra1'], 'removed' => []])),
        'A stock replacement shifted away from its original position passed.'
    );
});

$test('VGN-86 execution checks the live before-image, sanitizer output and exact readback', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();
    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after);
    $state = vg_bricks_tree_writer_vgn86_state($before);
    $writes = [];
    $completed = [];

    $records = VgBricksTreeWriter::executeTemplatePlan(
        $plan,
        static function (int $id) use (&$state): array { return $state[$id]; },
        static fn (int $id, array $candidate): array => $candidate,
        static function (int $id, array $candidate) use (&$state, &$writes): void {
            $writes[] = $id;
            $state[$id]['elements'] = $candidate;
        },
        static function (array $record) use (&$completed): void { $completed[] = $record; }
    );
    vg_bricks_tree_writer_test($writes === [124], 'VGN-86 execution did not save exactly template 124 once.');
    vg_bricks_tree_writer_test($state[124]['elements'] === $after, 'VGN-86 execution did not persist the exact planned tree.');
    vg_bricks_tree_writer_test(count($records) === 1 && $records[0]['status'] === 'verified', 'VGN-86 execution did not return a verified record.');
    vg_bricks_tree_writer_test($completed === $records, 'VGN-86 completion callback did not receive the verified record.');

    $staleState = vg_bricks_tree_writer_vgn86_state($after);
    $staleWrites = [];
    vg_bricks_tree_writer_expect_failure(
        static function () use ($plan, $staleState, &$staleWrites): void {
            VgBricksTreeWriter::executeTemplatePlan(
                $plan,
                static fn (int $id): array => $staleState[$id],
                static fn (int $id, array $candidate): array => $candidate,
                static function (int $id) use (&$staleWrites): void { $staleWrites[] = $id; }
            );
        },
        'A stale VGN-86 before-image was not refused before writing.'
    );
    vg_bricks_tree_writer_test($staleWrites === [], 'A stale VGN-86 before-image reached the save step.');

    $driftWrites = [];
    $driftState = vg_bricks_tree_writer_vgn86_state($before);
    vg_bricks_tree_writer_expect_failure(
        static function () use ($plan, $driftState, &$driftWrites): void {
            VgBricksTreeWriter::executeTemplatePlan(
                $plan,
                static fn (int $id): array => $driftState[$id],
                static function (int $id, array $candidate): array {
                    return vg_bricks_tree_writer_vgn86_edit($candidate, 'own001', static fn (array $element): array => array_replace($element, ['settings' => ['text' => 'Sanitized']]));
                },
                static function (int $id) use (&$driftWrites): void { $driftWrites[] = $id; }
            );
        },
        'A sanitizer change to the planned VGN-86 tree was not refused before writing.'
    );
    vg_bricks_tree_writer_test($driftWrites === [], 'A sanitizer-drifted VGN-86 tree reached the save step.');

    $readbackState = vg_bricks_tree_writer_vgn86_state($before);
    vg_bricks_tree_writer_expect_failure(
        static function () use ($plan, &$readbackState): void {
            VgBricksTreeWriter::executeTemplatePlan(
                $plan,
                static function (int $id) use (&$readbackState): array { return $readbackState[$id]; },
                static fn (int $id, array $candidate): array => $candidate,
                static function (int $id, array $candidate) use (&$readbackState): void {
                    $readbackState[$id]['elements'] = vg_bricks_tree_writer_vgn86_edit($candidate, 'own002', static fn (array $element): array => array_replace($element, ['settings' => ['text' => 'Drifted']]));
                }
            );
        },
        'A VGN-86 readback mismatch passed verification.'
    );
});

function vg_bricks_tree_writer_renumber(array $tree, array $map): array
{
    return array_map(static function (array $element) use ($map): array {
        $element['id'] = $map[$element['id']] ?? $element['id'];
        if (is_string($element['parent'])) {
            $element['parent'] = $map[$element['parent']] ?? $element['parent'];
        }
        if (isset($element['children'])) {
            $element['children'] = array_map(static fn (string $child): string => $map[$child] ?? $child, $element['children']);
        }

        return $element;
    }, $tree);
}

function vg_bricks_tree_writer_swap(array $tree, string $firstId, string $secondId): array
{
    $ids = array_column($tree, 'id');
    $first = array_search($firstId, $ids, true);
    $second = array_search($secondId, $ids, true);
    [$tree[$first], $tree[$second]] = [$tree[$second], $tree[$first]];

    return $tree;
}

function vg_bricks_tree_writer_move_before(array $tree, string $movedId, string $beforeId): array
{
    $moved = $tree[array_search($movedId, array_column($tree, 'id'), true)];
    $tree = array_values(array_filter($tree, static fn (array $element): bool => $element['id'] !== $movedId));
    $index = array_search($beforeId, array_column($tree, 'id'), true);
    array_splice($tree, $index, 0, [$moved]);

    return $tree;
}

$test('numeric-looking Bricks IDs keep their string identity in VGN-86 change lists', static function (): void {
    $map = ['81683c' => '812345', 'own001' => '100001', 'own002' => '100002', 'c0de01' => '100003', 'prod01' => '100004'];
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();
    $before = vg_bricks_tree_writer_renumber($before, $map);
    $after = vg_bricks_tree_writer_renumber($after, $map);

    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after, ['changed' => ['812345'], 'added' => ['100004'], 'removed' => ['100003']]);
    $documents = VgBricksTreeWriter::validateTemplatePlan($plan);
    vg_bricks_tree_writer_test($documents[124]['allowed_changed_ids'] === ['812345'], 'A numeric changed ID was not kept as its original string.');
    vg_bricks_tree_writer_test($documents[124]['allowed_added_ids'] === ['100004'], 'A numeric added ID was not kept as its original string.');
    vg_bricks_tree_writer_test($documents[124]['allowed_removed_ids'] === ['100003'], 'A numeric removed ID was not kept as its original string.');

    $withChild = vg_bricks_tree_writer_vgn86_edit($after, '100001', static fn (array $element): array => array_replace($element, ['children' => ['100005']]));
    $withChild[] = vg_bricks_tree_writer_node('100005', 'text-basic', '100001', [], ['label' => 'Numeric child']);
    $plan = vg_bricks_tree_writer_vgn86_plan(
        $before,
        $withChild,
        ['changed' => ['812345', '100001'], 'added' => ['100004', '100005'], 'removed' => ['100003']]
    );
    VgBricksTreeWriter::validateTemplatePlan($plan);

    $plan = vg_bricks_tree_writer_vgn86_plan(
        $before,
        $withChild,
        ['changed' => ['812345'], 'added' => ['100004', '100005'], 'removed' => ['100003']]
    );
    vg_bricks_tree_writer_expect_failure(
        static fn () => VgBricksTreeWriter::validateTemplatePlan($plan),
        'A child added under an unlisted numeric parent passed.'
    );
});

$test('numeric-looking Bricks IDs keep their string identity in VGN-5B child additions', static function (): void {
    $map = ['course1' => '171733', 'start01' => '100010', 'friend1' => '193933', 'remind1' => '100011'];
    [$before, $after] = vg_bricks_tree_writer_fixtures();
    $before = array_map(static fn (array $tree): array => vg_bricks_tree_writer_renumber($tree, $map), $before);
    $after = array_map(static fn (array $tree): array => vg_bricks_tree_writer_renumber($tree, $map), $after);
    $plan = vg_bricks_tree_writer_plan(
        $before,
        $after,
        [1733 => ['changed' => ['171733'], 'added' => ['100010']], 933 => ['changed' => ['193933'], 'added' => ['100011']]]
    );

    $documents = VgBricksTreeWriter::validatePlan($plan);
    vg_bricks_tree_writer_test($documents[1733]['allowed_added_ids'] === ['100010'], 'VGN-5B numeric added ID was not kept as a string.');
    vg_bricks_tree_writer_test($documents[933]['allowed_changed_ids'] === ['193933'], 'VGN-5B numeric changed ID was not kept as a string.');

    $state = vg_bricks_tree_writer_state($before);
    $records = VgBricksTreeWriter::execute(
        $plan,
        static function (int $id) use (&$state): array { return $state[$id]; },
        static fn (int $id, array $candidate): array => $candidate,
        static function (int $id, array $candidate) use (&$state): void { $state[$id]['elements'] = $candidate; }
    );
    vg_bricks_tree_writer_test(count($records) === 2, 'VGN-5B numeric child additions did not verify both targets.');
    vg_bricks_tree_writer_test($state[933]['elements'] === $after[933] && $state[1733]['elements'] === $after[1733], 'VGN-5B numeric child additions did not persist the exact planned trees.');
});

$test('protected top-level order cannot be reordered without a content change', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();
    $reordered = vg_bricks_tree_writer_swap($after, 'vgpr00', 'vgpr10');

    vg_bricks_tree_writer_expect_message(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $reordered)),
        'placement of protected element',
        'A reordered protected People and Event root passed without a content change.'
    );
});

$test('a non-protected root cannot be placed between protected roots', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();
    $between = vg_bricks_tree_writer_move_before($after, '81683c', 'vgpr10');

    vg_bricks_tree_writer_expect_message(
        static fn () => VgBricksTreeWriter::validateTemplatePlan(vg_bricks_tree_writer_vgn86_plan($before, $between)),
        'placement of protected element',
        'A non-protected root moved between protected roots passed.'
    );
});

$test('Bricks 2.5 request carries the reviewed native generation, including zero', static function (): void {
    $generation = VgBricksTreeWriter::reviewedReferenceGeneration('0', ['generation' => 0, 'complete' => true]);
    vg_bricks_tree_writer_test(VgBricksTreeWriter::nativeSaveRequest(124, 'wc_product', 'nonce', 'encoded', $generation) === [
        'postId' => 124, 'nonce' => 'nonce', 'content' => 'encoded', 'templateType' => 'wc_product',
        'referenceRenameGeneration' => 0,
    ], 'Bricks 2.5 request lost generation zero or added unrelated settings.');
});

$test('Bricks 2.5 rejects invalid, unavailable, stale and pending reference generations', static function (): void {
    foreach ([
        [null, ['generation' => 0, 'complete' => true], 'Reviewed'],
        ['00', ['generation' => 0, 'complete' => true], 'Reviewed'],
        ['-1', ['generation' => 0, 'complete' => true], 'Reviewed'],
        ['0', null, 'unavailable'],
        ['0', ['complete' => true], 'unavailable'],
        ['0', ['generation' => '0', 'complete' => true], 'unavailable'],
        ['0', ['generation' => -1, 'complete' => true], 'unavailable'],
        ['0', ['generation' => 0], 'unavailable'],
        ['0', ['generation' => 1, 'complete' => true], 'drifted'],
        ['0', ['generation' => 0, 'complete' => false], 'pending'],
    ] as [$reviewed, $status, $reason]) {
        vg_bricks_tree_writer_expect_message(
            static fn () => VgBricksTreeWriter::reviewedReferenceGeneration($reviewed, $status),
            $reason,
            'An unreviewed reference generation was accepted.'
        );
    }
});

$test('Bricks 2.4.5 page and template keep the existing save fields', static function (): void {
    vg_bricks_tree_writer_test(VgBricksTreeWriter::nativeSaveRequest(933, null, 'nonce', 'encoded') === [
        'postId' => 933, 'nonce' => 'nonce', 'content' => 'encoded',
    ], 'The legacy page request changed.');
    vg_bricks_tree_writer_test(VgBricksTreeWriter::nativeSaveRequest(1733, 'content', 'nonce', 'encoded') === [
        'postId' => 1733, 'nonce' => 'nonce', 'content' => 'encoded', 'templateType' => 'content',
    ], 'The legacy template request changed.');
});

$test('Native responses distinguish rejection, uncertainty and acknowledged save without leaking data', static function (): void {
    foreach ([
        ['{"success":true}', 'persisted_readback', null],
        ['{"success":false,"data":{"code":"builder_save_reference_generation_changed","message":"private"}}',
            'native_handler_rejection', 'builder_save_reference_generation_changed'],
        ['{"success":false,"data":{"code":"untrusted_code","message":"private"}}', 'native_handler_rejection', null],
        ['"unexpected raw output"', 'native_save_uncertain', null],
        [false, 'native_save_uncertain', null],
    ] as [$output, $stage, $code]) {
        vg_bricks_tree_writer_test(
            VgBricksTreeWriter::nativeSaveResponse($output) === ['stage' => $stage, 'native_code' => $code],
            'Native response classification or redaction differs.'
        );
    }
});

$test('Alpha and Boston refinement routes through the Template 124 writer but rejects alternate trees', static function (): void {
    [$before, $after] = vg_bricks_tree_writer_vgn86_fixtures();
    $plan = vg_bricks_tree_writer_vgn86_plan($before, $after);
    $plan['profile'] = 'vgn86-alpha-boston-124';
    vg_bricks_tree_writer_test(VgBricksTreeWriter::planProfile($plan) === 'vgn86', 'Refinement did not select the native 2.5 writer.');
    vg_bricks_tree_writer_expect_message(
        static fn () => VgBricksTreeWriter::validateTemplatePlan($plan),
        'exact Alpha and Boston',
        'Valid self-declared digests let an unreviewed refinement through.'
    );
    $plan['documents'][0]['post_id'] = 1733;
    vg_bricks_tree_writer_expect_message(
        static fn () => VgBricksTreeWriter::validateTemplatePlan($plan),
        'template identity',
        'The refinement can target a different document.'
    );
});

echo "{$tests} Bricks tree writer tests passed.\n";
