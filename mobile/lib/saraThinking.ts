type ThinkingIcon = 'Bot' | 'Database' | 'TrendingUp' | 'ScanSearch' | 'Table2' | 'BarChart3' | 'ListChecks';
export const thinkingStepInterval = 2000;
type ThinkingMessage = { text: string; icon: ThinkingIcon };
const thinkingRows: [ThinkingMessage, ThinkingMessage, ThinkingMessage][] = [
  [
    { text: 'razmišlja…', icon: 'Bot' },
    { text: 'čita tvoje pitanje…', icon: 'Bot' },
    { text: 'određuje šta treba provjeriti…', icon: 'Bot' },
  ],
  [
    { text: 'pristupa Pantheon bazi…', icon: 'Database' },
    { text: 'analizira podatke…', icon: 'TrendingUp' },
    { text: 'provjerava relevantne poslovne zapise…', icon: 'ScanSearch' },
  ],
  [
    { text: 'priprema tabelarni pregled…', icon: 'Table2' },
    { text: 'provjerava kako prikazati podatke grafikonom…', icon: 'BarChart3' },
    { text: 'slaže najvažnije rezultate u pregled…', icon: 'ListChecks' },
  ],
];
const messagesPerThinkingRow = thinkingRows[0].length;
export const lastThinkingStep = thinkingRows.length * messagesPerThinkingRow - 1;
const mj2ThinkingRows: typeof thinkingRows = [
  [
    { text: 'priprema traženi izvještaj…', icon: 'Bot' },
    { text: 'provjerava period i filtere…', icon: 'Bot' },
    { text: 'određuje obuhvat izvještaja…', icon: 'Bot' },
  ],
  [
    { text: 'čita podatke iz Pantheona…', icon: 'Database' },
    { text: 'povezuje radne naloge i dokumente…', icon: 'ScanSearch' },
    { text: 'obračunava vrijednosti izvještaja…', icon: 'TrendingUp' },
  ],
  [
    { text: 'priprema sažetu tabelu…', icon: 'Table2' },
    { text: 'priprema podatke za Excel…', icon: 'BarChart3' },
    { text: 'priprema prikaz izvještaja…', icon: 'ListChecks' },
  ],
];

export function thinkingMessages(step: number, report: boolean) {
  const rows = report ? mj2ThinkingRows : thinkingRows;
  const visible = Math.floor(step / messagesPerThinkingRow) + 1;
  return rows.slice(0, visible).map((phrases, index) => {
    const phrase = phrases[Math.min(step - index * messagesPerThinkingRow, phrases.length - 1)];
    const text = !report && step === 0 ? 'čita podatke…' : phrase.text;
    return { icon: phrase.icon, text: 'SaraAI ' + text };
  });
}
