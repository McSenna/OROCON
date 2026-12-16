from pathlib import Path
r=Path(__file__).resolve().parents[1]
def edit(path,old,new):
 p=r/path;s=p.read_text(encoding='utf-8');assert old in s,(path,old[:60]);p.write_text(s.replace(old,new),encoding='utf-8',newline='\n')
edit('frontend/src/pages/DocumentFinance.jsx', "const [request, setRequest] = useState(''), [summary, setSummary] = useState(null)", "const [request, setRequest] = useState(''), [summary, setSummary] = useState(null)\n  const [review, setReview] = useState(null), [stage, setStage] = useState('processing'), [attendee, setAttendee] = useState('resident')\n  const [proofs, setProofs] = useState([]), [requirements, setRequirements] = useState({})\n  const requestGeneration = useRef(0), mounted = useRef(true)\n  useEffect(() => { mounted.current = true; return () => { mounted.current = false; requestGeneration.current++ } }, [])")
edit('frontend/src/pages/DocumentFinance.jsx', '    setServices(f.data.data.services); setReceipts(r.data.data.receipts)', '    if (mounted.current) { setServices(f.data.data.services); setReceipts(r.data.data.receipts) }')
edit('frontend/src/pages/DocumentFinance.jsx', "  const requestId = () =>", """  const loadRequest = async () => {
    const id = requestId(), generation = ++requestGeneration.current
    const [a, b] = await Promise.all([api.get('/services/request-summary', { params: { request_id: id } }), api.get('/services/document-review', { params: { request_id: id } })])
    if (!mounted.current || generation !== requestGeneration.current) return
    setSummary(a.data.data); setReview(b.data.data?.policy?.configured ? b.data.data : null); setProofs([]); setRequirements({})
  }
  const requestId = () =>""")
edit('frontend/src/pages/DocumentFinance.jsx', "onChange={e => { setRequest(e.target.value); setSummary(null) }}", "onChange={e => { requestGeneration.current++; setRequest(e.target.value); setSummary(null); setReview(null); setProofs([]); setRequirements({}) }}")
edit('frontend/src/pages/DocumentFinance.jsx', "onClick={() => void act(async () => { const r = await api.get('/services/request-summary', { params: { request_id: requestId() } }); setSummary(r.data.data) })}", "onClick={() => void act(loadRequest)}")
edit('frontend/src/pages/DocumentFinance.jsx', '      <select className={field} aria-label="Requester outcome"', '''      {review && <fieldset><legend>Approved requirements: {review.policy.version}</legend>
        <label>Review stage<select aria-label="Review stage" value={stage} onChange={e => { setStage(e.target.value); setProofs([]); setRequirements({}) }}><option value="processing">Processing</option><option value="pickup">Pickup</option></select></label>
        <label>Attendee<select aria-label="Attendee type" value={attendee} onChange={e => { setAttendee(e.target.value); setProofs([]); setRequirements({}) }}><option value="resident">Resident</option>{review.policy.representatives_allowed && <option value="representative">Authorized representative</option>}</select></label>
        {(review.policy.proof_codes ?? []).map(code => <label key={code}><input type="checkbox" checked={proofs.includes(code)} onChange={e => setProofs(e.target.checked ? [...proofs, code] : proofs.filter(p => p !== code))} />{code}</label>)}
        {(review.policy.supporting_requirements ?? []).map(item => <label key={item.id}>{item.label}<select aria-label={item.label} value={requirements[item.id] ?? ''} onChange={e => setRequirements({ ...requirements, [item.id]: e.target.value })}><option value="">Not checked</option><option value="seen">Seen</option><option value="missing">Missing</option><option value="uncertain">Uncertain</option></select></label>)}
        <p>No extra identity photo is collected. Staff checks do not establish issuer authenticity.</p>
        <ul>{(review.review_history ?? []).map(h => <li key={h.id}>{h.stage}: {h.outcome}; {h.reason_code}; {h.created_at}; {h.current_context ? 'Current information' : 'Historical information'}</li>)}</ul>
      </fieldset>}
      <select className={field} aria-label="Requester outcome"''')
edit('frontend/src/pages/DocumentFinance.jsx', "disabled={busy || mutationBlocked || !summary || !policy} onClick={() => void act(() => api.post('/admin/services/requester', { request_id: requestId(), outcome, reason_code: reason, policy_ref: policy, operation_id: operation() }), true)}", "disabled={busy || mutationBlocked || !summary || !review || !policy} onClick={() => void act(async () => { await api.post('/admin/services/requester', { request_id: requestId(), outcome, reason_code: reason, policy_ref: policy, operation_id: operation(), stage, attendee_type: attendee, proof_codes: proofs, requirements, expected_check_id: review.latest_checks?.[stage]?.id ?? null }); await loadRequest() }, true)}")
edit('frontend/src/pages/DocumentFinance.jsx', '<td>{r.status}</td>', "<td>{r.status}<ul>{(r.reversal_history ?? []).map(h => <li key={h.id}>{h.kind}: {h.reason_code}; {h.created_at}</li>)}</ul></td>")
edit('mobile/src/screens/UnifiedServiceScreens.tsx', 'currency: string; status: string };', 'currency: string; status: string; reversal_history?: { id: string; kind: string; reason_code: string; created_at: string }[] };')
edit('mobile/src/screens/UnifiedServiceScreens.tsx', '<Button title="Print or save this payment PDF"', "{(r.reversal_history ?? []).map(h => <Text key={h.id}>{h.kind}: {h.reason_code}; {h.created_at}</Text>)}<Button title=\"Print or save this payment PDF\"")
edit('mobile/src/navigation/AppNavigator.tsx', 'const ProtectedFace = protectedScreen(FaceVerificationScreen)', '''const ProtectedFace = protectedScreen(FaceVerificationScreen)
const ProtectedCamera = protectedScreen(CameraScreen)
const ProtectedLiveness = protectedScreen(LivenessCheckScreen)
const ProtectedStatus = protectedScreen(RegistrationStatusScreen)
const ProtectedIdSelect = protectedScreen(IdSelectionScreen)
const ProtectedIdCapture = protectedScreen(IdCaptureScreen)
const ProtectedIdReview = protectedScreen(IdCaptureReviewScreen)
const ProtectedDetails = protectedScreen(RegistrationDetailsReviewScreen)''')
for a,b in [('CameraScreen','ProtectedCamera'),('LivenessCheckScreen','ProtectedLiveness'),('RegistrationStatusScreen','ProtectedStatus'),('IdSelectionScreen','ProtectedIdSelect'),('IdCaptureScreen','ProtectedIdCapture'),('IdCaptureReviewScreen','ProtectedIdReview'),('RegistrationDetailsReviewScreen','ProtectedDetails')]:
 edit('mobile/src/navigation/AppNavigator.tsx','component={'+a+'}','component={'+b+'}')
edit('tools/registration-native-lab.py', "'private-images','sessions','dispatch-quota'", "'private-images','sessions','dispatch-quota','pdf-scratch'")
print('UI_EDITS_COMPLETED_NO_LAUNCH')
