import { api } from '@/lib/api';

export type SearchResultType = 'student' | 'teacher' | 'staff' | 'receipt';

export interface SearchResult {
    type: SearchResultType;
    id: number;
    title: string;
    subtitle: string;
    /** In-app route that opens the record. */
    url: string;
}

/**
 * Results are filtered server-side by what the caller may read, so an accountant searching a name
 * gets the receipt and not the colleague's personnel record. Nothing here needs to know that.
 */
export async function search(q: string): Promise<SearchResult[]> {
    const { data } = await api.get('/api/v1/search', { params: { q } });
    return data.data as SearchResult[];
}
