/** SaraAI sends complete newline-delimited events. Network chunks may split a UTF-8 character. */
export async function readSaraStream<T>(response: Response, onMj2: () => void): Promise<T> {
  const reader = response.body?.getReader();
  const missing = 'SaraAI nije vratila odgovor.';
  if (!reader) throw new Error(missing);
  const decoder = new TextDecoder();
  let buffer = '';
  try {
    for (;;) {
      const { done, value } = await reader.read();
      buffer += decoder.decode(value, { stream: !done });
      const lines = buffer.split('\n');
      buffer = done ? '' : lines.pop() ?? '';
      for (const line of lines) {
        if (!line.trim()) continue;
        const event = JSON.parse(line);
        if (event.type === 'progress' && event.phase === 'mj2') onMj2();
        if (event.type === 'result' && event.reply) return event.reply as T;
        if (event.type === 'error') {
          throw new Error(event.status < 500 && event.message ? event.message : 'SaraAI trenutno nije dostupna.');
        }
      }
      if (done) throw new Error(missing);
    }
  } finally {
    reader.releaseLock();
  }
}
