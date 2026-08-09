import { useEffect, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Loader2, MessageSquarePlus, Search, Send, Sparkles, Trash2 } from 'lucide-react';
import { Badge, Button, Card, IconButton } from '@/components/ui';
import { ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import {
    askStreaming, deleteConversation, getConversation, listConversations, startConversation,
    toolLabel, type AiConversation, type AiMessage, type AiToolCall,
} from './api';

/** Openers that show what the assistant is actually for, rather than a blank box. */
const SUGGESTIONS = [
    'How many students are enrolled this year?',
    'How much is outstanding in fees, and how much of it is overdue?',
    'What was the attendance rate last month?',
    'Draft a short notice about the parent-teacher meeting on Thursday.',
];

interface PendingAnswer {
    text: string;
    tools: string[];
}

export default function AssistantPage() {
    const qc = useQueryClient();
    const { showToast } = useToast();

    const [activeId, setActiveId] = useState<number | null>(null);
    const [prompt, setPrompt] = useState('');
    const [pending, setPending] = useState<PendingAnswer | null>(null);
    const [deleting, setDeleting] = useState<AiConversation | null>(null);
    const cancelRef = useRef<(() => void) | null>(null);
    const threadRef = useRef<HTMLDivElement>(null);

    const { data: conversations = [] } = useQuery({ queryKey: ['ai-conversations'], queryFn: listConversations });

    const { data: conversation } = useQuery({
        queryKey: ['ai-conversation', activeId],
        queryFn: () => getConversation(activeId!),
        enabled: !!activeId,
    });

    // Close the stream if the panel unmounts mid-answer — otherwise EventSource
    // keeps the connection open and retries it.
    useEffect(() => () => cancelRef.current?.(), []);

    useEffect(() => {
        threadRef.current?.scrollTo({ top: threadRef.current.scrollHeight, behavior: 'smooth' });
    }, [conversation?.messages.length, pending?.text]);

    const remove = useMutation({
        mutationFn: (id: number) => deleteConversation(id),
        onSuccess: (_, id) => {
            qc.invalidateQueries({ queryKey: ['ai-conversations'] });
            if (activeId === id) setActiveId(null);
            setDeleting(null);
        },
        onError: (e) => showToast(toApiError(e).message, 'error'),
    });

    async function send(question: string) {
        const text = question.trim();
        if (!text || pending) return;

        let id = activeId;
        try {
            if (!id) {
                const created = await startConversation();
                id = created.id;
                setActiveId(id);
                qc.invalidateQueries({ queryKey: ['ai-conversations'] });
            }
        } catch (e) {
            showToast(toApiError(e).message, 'error');
            return;
        }

        setPrompt('');
        setPending({ text: '', tools: [] });

        // Show the question immediately; the server has it too.
        qc.setQueryData(['ai-conversation', id], (prev: typeof conversation) => prev && {
            ...prev,
            messages: [...prev.messages, {
                id: -Date.now(), role: 'user' as const, text, tool_calls: [], created_at: new Date().toISOString(),
            }],
        });

        cancelRef.current = askStreaming(id, text, (event) => {
            if (event.type === 'delta') {
                setPending((p) => ({ text: (p?.text ?? '') + event.text, tools: p?.tools ?? [] }));
            } else if (event.type === 'tool') {
                setPending((p) => ({ text: p?.text ?? '', tools: [...(p?.tools ?? []), event.name] }));
            } else if (event.type === 'done') {
                setPending(null);
                qc.invalidateQueries({ queryKey: ['ai-conversation', id] });
                qc.invalidateQueries({ queryKey: ['ai-conversations'] });
            } else {
                setPending(null);
                showToast(event.message, 'error');
                qc.invalidateQueries({ queryKey: ['ai-conversation', id] });
            }
        });
    }

    const messages = conversation?.messages ?? [];

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-[26px] font-bold tracking-tight text-fg">Assistant</h1>
                    <p className="mt-1 text-[14px] text-muted">
                        Ask about this branch, or get help drafting a notice. It looks figures up rather than guessing.
                    </p>
                </div>
                <Button variant="outline" onClick={() => { setActiveId(null); setPending(null); }}>
                    <MessageSquarePlus size={15} /> New conversation
                </Button>
            </div>

            <div className="grid gap-5 lg:grid-cols-[260px_1fr]">
                {/* History */}
                <Card className="h-fit">
                    <div className="px-4 pb-2 pt-4 text-[11px] font-semibold uppercase tracking-wide text-faint">
                        Recent
                    </div>
                    <div className="max-h-[420px] overflow-y-auto px-2 pb-3">
                        {conversations.length === 0 ? (
                            <p className="px-2 py-6 text-center text-[13px] text-muted">No conversations yet.</p>
                        ) : (
                            conversations.map((c) => (
                                <div
                                    key={c.id}
                                    className={cn(
                                        'group flex items-center gap-1 rounded-xl px-2',
                                        activeId === c.id ? 'bg-brand-50 dark:bg-brand-500/10' : 'hover:bg-surface-2',
                                    )}
                                >
                                    <button
                                        onClick={() => { setActiveId(c.id); setPending(null); }}
                                        className="min-w-0 flex-1 py-2 text-left"
                                    >
                                        <div className={cn(
                                            'truncate text-[13px]',
                                            activeId === c.id ? 'font-semibold text-brand-700 dark:text-brand-300' : 'text-fg',
                                        )}>
                                            {c.title}
                                        </div>
                                        <div className="text-[11px] text-faint">
                                            {c.message_count} message{c.message_count === 1 ? '' : 's'}
                                        </div>
                                    </button>
                                    <IconButton
                                        aria-label="Delete conversation"
                                        className="h-7 w-7 opacity-0 group-hover:opacity-100"
                                        onClick={() => setDeleting(c)}
                                    >
                                        <Trash2 size={14} />
                                    </IconButton>
                                </div>
                            ))
                        )}
                    </div>
                </Card>

                {/* Thread */}
                <Card className="flex min-h-[560px] flex-col">
                    <div ref={threadRef} className="flex-1 space-y-4 overflow-y-auto p-5">
                        {messages.length === 0 && !pending ? (
                            <Welcome onPick={send} />
                        ) : (
                            <>
                                {messages.map((m) => <Bubble key={m.id} message={m} />)}
                                {pending && <PendingBubble pending={pending} />}
                            </>
                        )}
                    </div>

                    <form
                        onSubmit={(e) => { e.preventDefault(); send(prompt); }}
                        className="flex items-end gap-2 border-t border-border p-4"
                    >
                        <textarea
                            value={prompt}
                            onChange={(e) => setPrompt(e.target.value)}
                            onKeyDown={(e) => {
                                // Enter sends, Shift+Enter breaks the line — the convention
                                // every chat box uses.
                                if (e.key === 'Enter' && !e.shiftKey) {
                                    e.preventDefault();
                                    send(prompt);
                                }
                            }}
                            rows={2}
                            placeholder="Ask about students, fees, attendance, results…"
                            className="min-h-[46px] flex-1 resize-y rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25"
                        />
                        <Button type="submit" disabled={!prompt.trim() || !!pending} className="h-[46px]">
                            {pending ? <Loader2 size={16} className="animate-spin" /> : <Send size={16} />}
                            Send
                        </Button>
                    </form>
                </Card>
            </div>

            <ConfirmDialog
                open={!!deleting}
                onClose={() => setDeleting(null)}
                onConfirm={() => deleting && remove.mutate(deleting.id)}
                busy={remove.isPending}
                title="Delete conversation"
                message={`"${deleting?.title}" and its messages will be removed. This cannot be undone.`}
            />
        </div>
    );
}

function Welcome({ onPick }: { onPick: (prompt: string) => void }) {
    return (
        <div className="flex h-full flex-col items-center justify-center gap-5 py-10 text-center">
            <div className="grid h-14 w-14 place-items-center rounded-2xl bg-brand-600 text-white shadow-[var(--shadow-soft)]">
                <Sparkles size={24} />
            </div>
            <div>
                <p className="text-[16px] font-semibold text-fg">Ask about this branch</p>
                <p className="mx-auto mt-1 max-w-md text-[13.5px] text-muted">
                    It can look up numbers for this branch only, and it reads summaries rather than
                    individual records — so it can tell you the pass rate, not one student’s marks.
                </p>
            </div>
            <div className="grid w-full max-w-lg gap-2">
                {SUGGESTIONS.map((s) => (
                    <button
                        key={s}
                        onClick={() => onPick(s)}
                        className="rounded-xl border border-border px-3.5 py-2.5 text-left text-[13.5px] text-fg transition-colors hover:border-border-strong hover:bg-surface-2"
                    >
                        {s}
                    </button>
                ))}
            </div>
        </div>
    );
}

function Bubble({ message }: { message: AiMessage }) {
    const isUser = message.role === 'user';

    return (
        <div className={cn('flex', isUser ? 'justify-end' : 'justify-start')}>
            <div className={cn('max-w-[85%] space-y-1.5', isUser && 'items-end')}>
                {!isUser && message.tool_calls.length > 0 && <ToolChips tools={message.tool_calls} />}
                <div className={cn(
                    'whitespace-pre-wrap rounded-2xl px-4 py-2.5 text-[14px] leading-relaxed',
                    isUser
                        ? 'bg-brand-600 text-white'
                        : 'bg-surface-2 text-fg',
                )}>
                    {message.text}
                </div>
            </div>
        </div>
    );
}

function PendingBubble({ pending }: { pending: PendingAnswer }) {
    return (
        <div className="flex justify-start">
            <div className="max-w-[85%] space-y-1.5">
                {pending.tools.length > 0 && (
                    <ToolChips tools={pending.tools.map((name) => ({ name, ok: true }))} running />
                )}
                <div className="rounded-2xl bg-surface-2 px-4 py-2.5 text-[14px] leading-relaxed text-fg">
                    {pending.text
                        ? <span className="whitespace-pre-wrap">{pending.text}</span>
                        : <span className="inline-flex items-center gap-2 text-muted">
                            <Loader2 size={14} className="animate-spin" /> Thinking…
                        </span>}
                </div>
            </div>
        </div>
    );
}

/** Says where a figure came from, so nobody has to take a number on trust. */
function ToolChips({ tools, running }: { tools: AiToolCall[]; running?: boolean }) {
    return (
        <div className="flex flex-wrap items-center gap-1.5">
            {tools.map((tool, i) => (
                <Badge key={i} tone={tool.ok ? 'neutral' : 'warning'} size="sm">
                    {running ? <Loader2 size={11} className="animate-spin" /> : <Search size={11} />}
                    {running ? 'Checking' : 'Checked'} {toolLabel(tool.name)}
                </Badge>
            ))}
        </div>
    );
}
