<?php

namespace App\Services\AiAssistant;

use App\Services\AiAssistant\Tools\ToolRegistry;

/**
 * Every tool the model is given: the data tools this login may use, the page
 * tools (run in the person's browser, AI.7), show_table / show_chart, and
 * offer_replies (the reply with follow-up buttons, which ends the turn).
 */
class AssistantTools
{
    public const OFFER_REPLIES = 'offer_replies';

    public const MAX_REPLIES = 4;

    public const MAX_REPLY_CHARS = 60;

    public const SHOW_CHART = 'show_chart';

    public const SHOW_TABLE = 'show_table';

    public const NAVIGATE = 'navigate';

    public const HIGHLIGHT = 'highlight';

    public const CLICK = 'click';

    public const READ_PAGE = 'read_page';

    /** The tools the browser runs in the page, with the person's own session (ported from the ssis demo guide). */
    public const PAGE_TOOLS = [self::NAVIGATE, self::HIGHLIGHT, self::CLICK, self::READ_PAGE];

    private const TABLE_ROWS = 15;

    private const TABLE_COLUMNS = 5;

    private const CHART_POINTS = 40;

    private const CHART_SERIES = 3;

    public function __construct(private ToolRegistry $registry) {}

    /** @return array<int, array<string, mixed>> */
    public function definitions(AssistantUser $user): array
    {
        // Every call's input streams as it is written, so an offer's message
        // shows word by word. The input is then not validated by the API;
        // each tool checks its own.
        $tools = [...$this->registry->definitionsFor($user), ...self::pageTools(), self::showTable(), self::showChart(), self::offerReplies()];

        return array_map(fn (array $tool) => [...$tool, 'eager_input_streaming' => true], $tools);
    }

    /**
     * Open, read, point at and press things on the person's screen. Nothing
     * here changes data: the browser refuses to press save / delete / approve
     * and the like (the person does that), and opens only the pages
     * PageAccess allows.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function pageTools(): array
    {
        return [
            [
                'name' => self::NAVIGATE,
                'description' => 'Open a page in the person\'s browser and get back what it shows. Allowed: a page listed under "Menu pages you can open", a page under one, '
                    .'or a link a lookup tool gave (an order\'s or customer\'s page). Anything else comes back as an error. '
                    .'The whole page reloads (the chat stays open), so call it once per turn, last among the page tools; a highlight or click after it in the same turn runs on the new page. '
                    .'To explain a page, call navigate alone (no offer_replies): you get the page back and then explain it, pointing with highlight. '
                    .'To just take the person there (e.g. "order kholo"), call it together with offer_replies: the page opens after your message.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'page' => ['type' => 'string', 'description' => 'The path, for example /orders-view or /order-detail/123456.'],
                    ],
                    'required' => ['page'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => self::HIGHLIGHT,
                'description' => 'Put a spotlight on one thing on the page the person is looking at, with a short note beside it, so they see where it is. '
                    .'It stays until they click or about ten seconds pass. The label must be visible on the page now: take it from the latest page snapshot '
                    .'(or a sidebar menu title). Comes back with whether it was found, and the labels that are visible if it was not.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'label' => ['type' => 'string', 'description' => 'The exact visible text of a button, link, tab, menu item, column heading, card title or field label.'],
                        'note' => ['type' => 'string', 'description' => 'A few words shown beside the spotlight, in the language you are chatting in.'],
                    ],
                    'required' => ['label'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => self::CLICK,
                'description' => 'Press something on the person\'s screen that only shows or filters: a link, a tab, a row\'s View / Detail button, a Search / Filter button, a report link. '
                    .'The pointer moves there first so they see what was pressed, and you get back what the screen shows afterwards (the page may reload). '
                    .'Anything that changes data (save, delete, approve, void, cancel, update, submit a form and the like), prints or downloads a file is refused: point at it with highlight and ask the person to press it.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'label' => ['type' => 'string', 'description' => 'The exact visible text of the thing to press, from the latest page snapshot.'],
                    ],
                    'required' => ['label'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => self::READ_PAGE,
                'description' => 'Read what the person\'s current page shows right now: its heading, the visible text (tables one row per line), the values in its filters, and the labels that can be highlighted. '
                    .'Use it when they ask about the screen in front of them ("is page pe kya hai", "ye number kya hai"), or when they changed something since your last snapshot.',
                'input_schema' => ['type' => 'object', 'properties' => (object) [], 'additionalProperties' => false],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function showTable(): array
    {
        return [
            'name' => self::SHOW_TABLE,
            'description' => 'Show a small table in the chat, under your message. Use it for every comparison (this month vs last month, branch vs branch, product vs product) '
                .'and for any list of 3 or more items with figures, instead of writing the figures in sentences. '
                .'Write each cell as the person should read it ("Rs 78.6 lakh", "4,846", "28.2%"); copy the figures from tool results, never make them up. '
                .'Put the change in its own column starting with ▲ for up or ▼ for down ("▼ 25.1%"). At most '.self::TABLE_ROWS.' rows and '.self::TABLE_COLUMNS.' columns. '
                .'Keep every cell short — a number or a few words, never a sentence; the chat is narrow (about 380 px). An explanation goes in note, or in your message. '
                .'Call it together with offer_replies.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'Short title, in the chat\'s language.'],
                    'columns' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => self::TABLE_COLUMNS, 'description' => 'Column headings, short ("", "November", "October", "Farq").'],
                    'rows' => ['type' => 'array', 'maxItems' => self::TABLE_ROWS, 'items' => ['type' => 'array', 'items' => ['type' => 'string']], 'description' => 'One array of cells per row, same length as columns; the first cell names the row.'],
                    'note' => ['type' => 'string', 'description' => 'Optional one-line footnote under the table.'],
                ],
                'required' => ['columns', 'rows'],
                'additionalProperties' => false,
            ],
        ];
    }

    /**
     * The table as the browser draws it, or null when the input cannot make one.
     *
     * @param  array<string, mixed>  $input
     * @return array{title: string, columns: array<int, string>, rows: array<int, array<int, string>>, note: string}|null
     */
    public static function table(array $input): ?array
    {
        $cell = fn ($v) => mb_substr(is_scalar($v) ? trim((string) $v) : '', 0, 60);
        $columns = collect(is_array($input['columns'] ?? null) ? $input['columns'] : [])->take(self::TABLE_COLUMNS)->map($cell)->values()->all();

        if (count($columns) < 2) {
            return null;
        }

        $rows = collect(is_array($input['rows'] ?? null) ? $input['rows'] : [])->take(self::TABLE_ROWS)
            ->filter(fn ($row) => is_array($row) && $row !== [])
            ->map(fn ($row) => array_pad(array_map($cell, array_slice(array_values($row), 0, count($columns))), count($columns), ''))
            ->values()->all();

        if ($rows === []) {
            return null;
        }

        return [
            'title' => $cell($input['title'] ?? ''),
            'columns' => $columns,
            'rows' => $rows,
            'note' => mb_substr(is_scalar($input['note'] ?? null) ? trim((string) $input['note']) : '', 0, 200),
        ];
    }

    /** @return array<string, mixed> */
    private static function showChart(): array
    {
        return [
            'name' => self::SHOW_CHART,
            'description' => 'Draw a small chart in the chat, under your message. Use it when a trend or a comparison of 4 or more values is clearer as a picture '
                .'(sales by day or month, branches, hours, weekdays, top products). Copy the values exactly from a tool result in this conversation; never make them up. '
                .'At most one chart per answer. Call it together with offer_replies, or before it.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'Short title, in the chat\'s language.'],
                    'type' => ['type' => 'string', 'enum' => ['bar', 'line'], 'description' => 'line for time, bar for comparing things.'],
                    'labels' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => self::CHART_POINTS, 'description' => 'One label per point (day, month, branch...). Keep them short.'],
                    'series' => [
                        'type' => 'array',
                        'maxItems' => self::CHART_SERIES,
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'name' => ['type' => 'string'],
                                'values' => ['type' => 'array', 'items' => ['type' => 'number']],
                            ],
                            'required' => ['name', 'values'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'unit' => ['type' => 'string', 'enum' => ['Rs', 'qty', '%', 'receipts'], 'description' => 'What the values are.'],
                ],
                'required' => ['title', 'type', 'labels', 'series'],
                'additionalProperties' => false,
            ],
        ];
    }

    /**
     * The chart as the browser draws it, or null when the input cannot make one.
     *
     * @param  array<string, mixed>  $input
     * @return array{title: string, type: string, unit: ?string, labels: array<int, string>, series: array<int, array{name: string, values: array<int, float>}>}|null
     */
    public static function chart(array $input): ?array
    {
        $labels = collect(is_array($input['labels'] ?? null) ? $input['labels'] : [])
            ->take(self::CHART_POINTS)->map(fn ($l) => mb_substr(is_scalar($l) ? (string) $l : '', 0, 30))->values()->all();

        $series = collect(is_array($input['series'] ?? null) ? $input['series'] : [])->take(self::CHART_SERIES)
            ->filter(fn ($s) => is_array($s) && is_array($s['values'] ?? null))
            ->map(fn ($s) => [
                'name' => mb_substr(is_scalar($s['name'] ?? null) ? (string) $s['name'] : '', 0, 40),
                'values' => collect($s['values'])->take(count($labels))->map(fn ($v) => is_numeric($v) ? (float) $v : 0.0)->values()->all(),
            ])->values()->all();

        if (count($labels) < 2 || $series === []) {
            return null;
        }

        return [
            'title' => mb_substr(is_scalar($input['title'] ?? null) ? (string) $input['title'] : '', 0, 80),
            'type' => ($input['type'] ?? null) === 'line' ? 'line' : 'bar',
            'unit' => in_array($input['unit'] ?? null, ['Rs', 'qty', '%', 'receipts'], true) ? $input['unit'] : null,
            'labels' => $labels,
            'series' => $series,
        ];
    }

    /** @return array<string, mixed> */
    private static function offerReplies(): array
    {
        return [
            'name' => self::OFFER_REPLIES,
            'description' => 'Send your final message to the person with up to four short follow-up questions as buttons under it, so they can ask the next thing with one click. '
                .'Put your whole answer in message. Text you write outside it is shown too, so before data tools write nothing or a few words at most ("Dekhti hoon..."), and never repeat the answer outside message. '
                .'Call it last, after your data tools; your turn then ends and waits for the person.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'message' => [
                        'type' => 'string',
                        'description' => 'Your message, exactly as the person should read it in the chat.',
                    ],
                    'replies' => [
                        'type' => 'array',
                        'items' => ['type' => 'string', 'maxLength' => self::MAX_REPLY_CHARS],
                        'minItems' => 1,
                        'maxItems' => self::MAX_REPLIES,
                        'description' => 'Follow-ups the person is likely to want next, written as they would type them, in their language.',
                    ],
                ],
                'required' => ['message', 'replies'],
                'additionalProperties' => false,
            ],
        ];
    }

    /** @param  array<string, mixed>  $input */
    public static function message(array $input): string
    {
        return is_string($input['message'] ?? null) ? trim($input['message']) : '';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{options: array<int, string>}
     */
    public static function replies(array $input): array
    {
        $options = collect(is_array($input['replies'] ?? null) ? $input['replies'] : [])
            ->filter(fn ($reply) => is_string($reply) && trim($reply) !== '')
            ->map(fn (string $reply) => mb_substr(trim($reply), 0, self::MAX_REPLY_CHARS))
            ->unique()
            ->take(self::MAX_REPLIES)
            ->values()
            ->all();

        return ['options' => $options];
    }
}
