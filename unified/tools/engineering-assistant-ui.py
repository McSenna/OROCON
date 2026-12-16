from pathlib import Path
p=Path(__file__).resolve().parents[1]/'mobile/src/screens/UnifiedServiceScreens.tsx'
s=p.read_text(encoding='utf-8');start=s.index('export function ServiceAssistantScreen()')
s=s[:start]+'''type GuideTurn = { question: string; answer: string; mode: string; sources: { reference: string; version: string }[] };
export function ServiceAssistantScreen() {
  const [question, setQuestion] = useState(''), [turns, setTurns] = useState<GuideTurn[]>([]), [message, setMessage] = useState(''), [busy, setBusy] = useState(false);
  const epoch = useRef(0), lock = useRef(false);
  const clear = () => { epoch.current++; lock.current = false; setQuestion(''); setTurns([]); setMessage(''); setBusy(false); };
  useEffect(() => {
    const listener = AppState.addEventListener('change', state => { if (state !== 'active') clear(); });
    return () => { epoch.current++; lock.current = false; listener.remove(); };
  }, []);
  const ask = async () => {
    if (lock.current || !question.trim()) return; lock.current = true;
    const e = epoch.current, asked = question.trim(); setBusy(true); setMessage('Loading approved guidance...');
    try {
      const r = await api.post('/services/assistant', { question: asked });
      if (e !== epoch.current) return;
      const v = r.data.data;
      if (!r.data.success || typeof v?.answer !== 'string' || !Array.isArray(v?.sources)
        || !['guide_unavailable', 'approved_guide', 'provider_selected_approved_guide'].includes(v.mode)) throw Error('Invalid guidance');
      setTurns(old => [...old.slice(-9), { question: asked, answer: v.answer, mode: v.mode, sources: v.sources }]); setQuestion(''); setMessage('');
    } catch { if (e === epoch.current) setMessage('Guidance unavailable. Ask the barangay office; no policy or fee is assumed.'); }
    finally { if (e === epoch.current) { lock.current = false; setBusy(false); } }
  };
  return <ScrollView contentContainerStyle={{ padding: 20, gap: 12 }}><Text accessibilityRole="header">Service guide</Text>
    <Text>Approved sources only. Do not enter personal, identity or payment information. Conversation stays in this view and is cleared when the app backgrounds. Questions are not sent to the optional AI source selector.</Text>
    {turns.map((turn, i) => <React.Fragment key={i}><Text>You: {turn.question}</Text><Text>{turn.answer}</Text>
      <Text>{turn.mode === 'provider_selected_approved_guide' ? 'AI-selected approved sources' : turn.mode === 'approved_guide' ? 'Approved guide; no AI used' : 'No approved answer'}</Text>
      {turn.sources.map((source, n) => <Text key={n}>{source.reference} ({source.version})</Text>)}</React.Fragment>)}
    <TextInput accessibilityLabel="Service question" value={question} maxLength={500} onChangeText={setQuestion} editable={!busy} />
    <Button title="Ask service guide" disabled={busy || !question.trim()} onPress={() => void ask()} /><Text>{message}</Text>
    <Button title="Clear conversation" onPress={clear} />
  </ScrollView>;
}
'''
p.write_text(s,encoding='utf-8',newline='\n');print('ASSISTANT_UI_UPDATED_NO_PROVIDER_CALLS')
