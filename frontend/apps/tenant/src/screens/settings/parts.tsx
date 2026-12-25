import { messageOf, useLanguage, useToast } from '@iyanext/ui'
import { useMutation } from '@tanstack/react-query'
import { refreshConfig } from '../../session'

/** Save, say so, and let every screen pick up the change. */
export function useSave<T>(save: (value: T) => Promise<unknown>, options: { said?: string; onSaved?: () => void } = {}) {
  const { t } = useLanguage()
  const toast = useToast()
  return useMutation({
    mutationFn: async (value: T) => { await save(value); await refreshConfig() },
    onSuccess: () => { toast.show(options.said ?? t('saved')); options.onSaved?.() },
    onError: (e) => toast.show(messageOf(e, t('something_wrong')), 'bad'),
  })
}
