import { api } from '@/lib/api';

export interface AiConversation {
    id: number;
    title: string;
    model: string;
    message_count: number;
    input_tokens: number;
    output_tokens: number;
    last_message_at: string | null;
    created_at: string;
}

export interface AiToolCall {
    name: string;
    ok: boolean;
}

export interface AiMessage {
    id: number;
    role: 'user' | 'assistant';
    text: string;
    tool_calls: AiToolCall[];
    created_at: string;
}

export interface AiConversationDetail extends AiConversation {
    messages: AiMessage[];
}

/** Events the SSE stream pushes while an answer is being produced. */
export type AiStreamEvent =
    | { type: 'delta'; text: string }
    | { type: 'tool'; name: string }
    | { type: 'done'; id: number; text: string; tool_calls: AiToolCall[] }
    | { type: 'error'; message: string };

const base = '/api/v1/ai';

export async function listConversations(): Promise<AiConversation[]> {
    const { data } = await api.get(`${base}/conversations`);
    return data.data as AiConversation[];
}

export async function getConversation(id: number): Promise<AiConversationDetail> {
    const { data } = await api.get(`${base}/conversations/${id}`);
    return data.data as AiConversationDetail;
}

export async function startConversation(): Promise<AiConversation> {
    const { data } = await api.post(`${base}/conversations`);
    return data.data as AiConversation;
}

export async function deleteConversation(id: number): Promise<void> {
    await api.delete(`${base}/conversations/${id}`);
}

/**
 * Ask a question and watch the answer arrive.
 *
 * EventSource rather than fetch: it reconnects and parses SSE framing for free,
 * and carries the session cookie same-origin. It can only issue GETs, which is
 * why the prompt travels in the query string.
 *
 * Returns a cancel function — call it when the user navigates away, or the
 * browser will keep the connection open and retry it.
 */
export function askStreaming(
    conversationId: number,
    prompt: string,
    onEvent: (event: AiStreamEvent) => void,
): () => void {
    const url = `${base}/conversations/${conversationId}/stream?prompt=${encodeURIComponent(prompt)}`;
    const source = new EventSource(url, { withCredentials: true });

    source.onmessage = (message) => {
        let event: AiStreamEvent;
        try {
            event = JSON.parse(message.data) as AiStreamEvent;
        } catch {
            return;
        }

        onEvent(event);

        // The server closes after these; closing here too stops EventSource
        // from treating the end of the stream as a dropped connection and
        // re-issuing the whole question.
        if (event.type === 'done' || event.type === 'error') source.close();
    };

    source.onerror = () => {
        source.close();
        onEvent({ type: 'error', message: 'The connection to the assistant dropped.' });
    };

    return () => source.close();
}

/** Human labels for the lookups the assistant can run. */
export const TOOL_LABELS: Record<string, string> = {
    student_counts: 'student numbers',
    fee_dues_summary: 'fee dues',
    attendance_stats: 'attendance',
    exam_results_summary: 'exam results',
    staff_summary: 'staff numbers',
    branch_calendar: 'the calendar',
};

export function toolLabel(name: string): string {
    return TOOL_LABELS[name] ?? name.replace(/_/g, ' ');
}
