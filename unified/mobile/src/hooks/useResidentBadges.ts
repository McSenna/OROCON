import { useFocusEffect } from '@react-navigation/native'
import { useCallback, useEffect, useMemo, useState } from 'react'

import api from '@/src/services/api'
import type { ListComplaintsApiResponse } from '@/src/types/complaint'
import type { ListDocumentsApiResponse } from '@/src/types/document'
import { createResidentBadgeController } from '@/src/utils/residentBadges'

export function useResidentBadges(userId: number | undefined, sessionEpoch: number, verificationStatus?: string) {
  const controller = useMemo(() => createResidentBadgeController({ userId, sessionEpoch }, async () => {
    if (!userId) return { documents: [], complaints: [] }
    const [documents, complaints] = await Promise.all([
      api.get<ListDocumentsApiResponse>(`/document/user/${userId}`),
      api.get<ListComplaintsApiResponse>(`/complaint/user/${userId}`),
    ])
    const documentRows = documents.data?.data?.requests
    const complaintRows = complaints.data?.data?.complaints
    if (!documents.data?.success || !complaints.data?.success || !Array.isArray(documentRows) || !Array.isArray(complaintRows)) {
      throw new Error('Badge data unavailable')
    }
    return { documents: documentRows, complaints: complaintRows }
  }, verificationStatus), [userId, sessionEpoch, verificationStatus])

  const [snapshot, setSnapshot] = useState({ controller, badges: controller.snapshot() })
  useEffect(() => {
    const unsubscribe = controller.subscribe(badges => setSnapshot({ controller, badges }))
    return () => { unsubscribe(); controller.blur() }
  }, [controller])

  useFocusEffect(useCallback(() => {
    if (userId) controller.focus()
    return () => controller.blur()
  }, [controller, userId]))

  return {
    // Hide previous scope data during the render before effect cleanup runs.
    badges: snapshot.controller === controller ? snapshot.badges : controller.snapshot(),
    refreshBadges: useCallback(() => { void controller.refresh() }, [controller]),
  }
}
