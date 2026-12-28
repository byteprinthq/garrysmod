/** What an update takes. From the source comes the source, from a release its file; with none or several files the person chooses. */
export const updateOf = (from: { source?: string }, files?: { name: string }[]): { asset: string | null } | 'ask' | 'choose' =>
    from.source === '1' ? { asset: null } : !files ? 'ask' : files.length === 1 ? { asset: files[0]!.name } : 'choose';
