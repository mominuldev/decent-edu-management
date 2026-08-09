import { api } from '@/lib/api';

export type QuestionType = 'mcq' | 'short' | 'broad' | 'true_false' | 'fill_blank';
export type Difficulty = 'easy' | 'medium' | 'hard';

export interface QuestionOption { text: string; is_correct?: boolean }

export interface Question {
    id: number;
    subject_id: number;
    subject_name: string | null;
    class_id: number | null;
    class_name: string | null;
    type: QuestionType;
    difficulty: Difficulty;
    marks: number;
    body: string;
    body_bn: string | null;
    options: QuestionOption[];
    answer: string | null;
    status: boolean;
}

export interface PaperItem {
    question_id: number;
    serial: number;
    marks: number;
    type: QuestionType | null;
    body: string | null;
    options: QuestionOption[];
}

export interface Paper {
    id: number;
    title: string;
    subject_id: number;
    subject_name: string | null;
    exam_id: number | null;
    exam_name: string | null;
    total_marks: number;
    duration_minutes: number | null;
    instructions: string | null;
    items: PaperItem[];
}

export interface PaperSummary {
    id: number;
    title: string;
    subject_name: string | null;
    exam_name: string | null;
    question_count: number;
    total_marks: number;
    duration_minutes: number | null;
}

const base = '/api/v1/question-bank';

export const QUESTION_TYPES: { value: QuestionType; label: string }[] = [
    { value: 'mcq', label: 'Multiple choice' },
    { value: 'short', label: 'Short answer' },
    { value: 'broad', label: 'Broad answer' },
    { value: 'true_false', label: 'True / false' },
    { value: 'fill_blank', label: 'Fill in the blank' },
];

export const DIFFICULTIES: { value: Difficulty; label: string }[] = [
    { value: 'easy', label: 'Easy' },
    { value: 'medium', label: 'Medium' },
    { value: 'hard', label: 'Hard' },
];

export async function listQuestions(params?: Record<string, unknown>) {
    const { data } = await api.get(`${base}/questions`, { params });
    return data as { data: Question[]; meta: { pagination: { total: number; last_page: number; current_page: number } } };
}

export async function createQuestion(payload: Partial<Question>): Promise<Question> {
    const { data } = await api.post(`${base}/questions`, payload);
    return data.data as Question;
}

export async function updateQuestion(id: number, payload: Partial<Question>): Promise<Question> {
    const { data } = await api.put(`${base}/questions/${id}`, payload);
    return data.data as Question;
}

export async function deleteQuestion(id: number): Promise<void> {
    await api.delete(`${base}/questions/${id}`);
}

export async function listPapers(): Promise<PaperSummary[]> {
    const { data } = await api.get(`${base}/papers`);
    return data.data as PaperSummary[];
}

export async function getPaper(id: number): Promise<Paper> {
    const { data } = await api.get(`${base}/papers/${id}`);
    return data.data as Paper;
}

export async function createPaper(payload: Record<string, unknown>): Promise<Paper> {
    const { data } = await api.post(`${base}/papers`, payload);
    return data.data as Paper;
}

export async function deletePaper(id: number): Promise<void> {
    await api.delete(`${base}/papers/${id}`);
}

export async function setPaperItems(id: number, items: { question_id: number; marks_override?: number }[]): Promise<Paper> {
    const { data } = await api.post(`${base}/papers/${id}/items`, { items });
    return data.data as Paper;
}

export async function autoFillPaper(id: number, payload: { target_marks: number; difficulty?: Difficulty; types?: QuestionType[] }): Promise<Paper> {
    const { data } = await api.post(`${base}/papers/${id}/auto-fill`, payload);
    return data.data as Paper;
}

export interface PrintSettingType {
    type: string;
    label: string;
    selected: string;
    designs: { key: string; description: string }[];
}

export async function getPrintSettings(): Promise<PrintSettingType[]> {
    const { data } = await api.get('/api/v1/reports/print-settings');
    return data.data as PrintSettingType[];
}

export async function setPrintDesign(type: string, designKey: string): Promise<PrintSettingType[]> {
    const { data } = await api.put('/api/v1/reports/print-settings', { type, design_key: designKey });
    return data.data as PrintSettingType[];
}
