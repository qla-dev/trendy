import { apiRequest } from "@/lib/api";
import type { AgeBand, Difficulty, GenderChoice } from '@/lib/caseGenerator';
import { Mark, type MarkConversation } from "./mark";
export type Workflow = {
  id: number;
  name: string;
  purpose: string;
  enabled: boolean;
};
export type PracticeScenario = { id: number; name: string; workflow_name: string };
export type PracticeReport = {
  summary: string;
  score: number | null;
  provisional: boolean;
  strengths: string[];
  improvements: string[];
  critical_errors: string[];
  criteria: {
    text: string;
    status: string;
    feedback: string;
    evidence: number[];
    excerpts: { role: string; text: string }[];
  }[];
};
export type Attempt = {
  conversation_id: number;
  status: string;
  brief: string;
  report: PracticeReport | null;
};
export const Practice = {
  workflows: () => apiRequest<Workflow[]>("/practice/workflows"),
  scenarios: (workflowId?: number, signal?: AbortSignal) => apiRequest<PracticeScenario[]>(
    `/practice/scenarios${workflowId ? `?workflow_id=${workflowId}` : ''}`, { signal },
  ),
  scenarioCounts: async (workflows: Workflow[], signal?: AbortSignal) => {
    const scenarios = await Practice.scenarios(undefined, signal);
    const counts = new Map<number, number>();
    const workflowsByName = Map.groupBy(workflows, workflow => workflow.name);
    const scenariosByName = Map.groupBy(scenarios, scenario => scenario.workflow_name);

    // The bulk list identifies parent workflows by name. Resolve duplicate names by ID.
    const ambiguous = workflows.filter(workflow => {
      if (workflowsByName.get(workflow.name)?.length !== 1) return true;
      counts.set(workflow.id, scenariosByName.get(workflow.name)?.length ?? 0);
      return false;
    });
    await Promise.allSettled(ambiguous.map(async workflow => {
      counts.set(workflow.id, (await Practice.scenarios(workflow.id, signal)).length);
    }));
    return counts;
  },
  preferences: (disabled: number[]) =>
    apiRequest("/practice/preferences", {
      method: "PUT",
      body: JSON.stringify({ disabled }),
    }),
  start: ({ workflowId, gender, ageBand, scenarioIds, difficulty }: {
    workflowId?: number; gender: GenderChoice; ageBand: AgeBand; scenarioIds: number[]; difficulty: Difficulty;
  }) =>
    apiRequest<MarkConversation>("/practice/start", {
      method: "POST",
      body: JSON.stringify({
        workflow_id: workflowId, mode: 'text_text', gender, age_band: ageBand,
        include_disabled_workflows: true, scenario_ids: scenarioIds, difficulty,
      }),
    }),
  attempt: (id: number) => apiRequest<Attempt>(`/practice/${id}`),
  event: (id: number, event_key: string, args: Record<string, unknown>) =>
    apiRequest<{ kind: string }>(`/practice/${id}/events`, {
      method: "POST",
      body: JSON.stringify({ ...args, event_key }),
    }),
  finish: async (id: number, transcript_complete = true) => {
    await Mark.flushTranscripts(id);
    return apiRequest(`/practice/${id}/finish`, {
      method: "POST",
      body: JSON.stringify({ transcript_complete }),
    });
  },
};
