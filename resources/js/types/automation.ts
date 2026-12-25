import type { CursorPaginated } from './access';
import type { ListOption } from './lists';

/** `App\Modules\Automation\Enums\OffsetUnit`. */
export type OffsetUnit = 'minutes' | 'hours' | 'days' | 'weeks';

export type StepOffset = {
    /** Null when the setting that holds it has no usable value. */
    value: number | null;
    /** The setting that holds the value; it is not changed on the rules page. */
    setting: string | null;
    unit: OffsetUnit;
    direction: 'before' | 'after';
    /** What it counts from, such as "the due date"; null for the start. */
    anchor: string | null;
    /** `HH:MM`, for days and weeks. */
    at: string | null;
    businessDays: boolean;
};

export type StepParam = string | number | boolean | null;

export type StepField = {
    name: string;
    label: string;
    /** `App\Modules\Automation\Enums\ParamFieldType`. */
    type: 'text' | 'number' | 'switch' | 'select';
    options: ListOption[];
    description: string | null;
    value: StepParam;
};

export type StepDetail = { label: string; value: string };

export type AutomationStep = {
    key: string;
    label: string;
    /** The module of the action when it is off; the step is then skipped. */
    switchedOffModule: string | null;
    /** Null for a step that runs straight away. */
    offset: StepOffset | null;
    latestOnly: boolean;
    details: StepDetail[];
    fields: StepField[];
};

export type AutomationRuleSummary = {
    id: number;
    name: string;
    description: string | null;
    trigger: string;
    conditions: string[];
    steps: AutomationStep[];
    isActive: boolean;
    /** False when it uses something that is no longer installed. */
    isComplete: boolean;
    /** The modules that are off and stop the whole rule. */
    switchedOffModules: string[];
    /** How many steps are planned and not done. */
    waiting: number;
};

export type AutomationRulesPageProps = {
    rules: AutomationRuleSummary[];
    timezone: string;
    canViewLog: boolean;
};

export type AutomationLogRow = {
    id: number;
    rule: string;
    step: string;
    details: StepDetail[];
    /** The title and url are null when the viewer may not see the record. */
    record: { type: string; title: string | null; url: string | null } | null;
    /** ISO 8601. */
    plannedAt: string | null;
    ranAt: string | null;
    state:
        | 'succeeded'
        | 'skipped'
        | 'failed'
        | 'waiting'
        | 'running'
        | 'retrying';
    explanation: string | null;
};

export type AutomationLogFilters = {
    show: 'runs' | 'waiting';
    rule: number | null;
    result: string | null;
};

export type AutomationLogPageProps = {
    rows: CursorPaginated<AutomationLogRow>;
    filters: AutomationLogFilters;
    rules: ListOption[];
    timezone: string;
    locale: string;
};
