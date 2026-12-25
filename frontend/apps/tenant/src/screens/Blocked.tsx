import { Button, Panel, useLanguage } from '@iyanext/ui'
import { queryClient, signOut } from '../session'
import { Outside } from './Outside'

export function Blocked({ message }: { message: string }) {
  const { t } = useLanguage()
  return (
    <Outside>
      <Panel>
        <h1 className="mb-3 text-2xl">{t('cannot_open')}</h1>
        <p role="alert" className="mb-6">{message}</p>
        <div className="flex flex-wrap gap-3">
          <Button onClick={() => void queryClient.invalidateQueries({ queryKey: ['me'] })}>{t('try_again')}</Button>
          <Button look="plain" onClick={() => void signOut()}>{t('sign_out')}</Button>
        </div>
      </Panel>
    </Outside>
  )
}
