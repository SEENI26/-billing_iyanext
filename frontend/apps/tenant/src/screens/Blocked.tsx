import { Button, Notice, useLanguage } from '@iyanext/ui'
import { useState } from 'react'
import { queryClient, signOut } from '../session'
import { ChooseBusiness, useBusinesses } from './ChooseBusiness'
import { SignInFrame } from './sign-in/SignInFrame'

export function Blocked({ message }: { message: string }) {
  const { t } = useLanguage()
  const [choosing, setChoosing] = useState(false)
  const others = useBusinesses().data?.some((b) => b.problem === null)
  if (choosing) return <ChooseBusiness onCancel={() => setChoosing(false)} />
  return (
    <SignInFrame title={t('cannot_open')}>
      <Notice tone="bad">{message}</Notice>
      <div className="mt-6 grid gap-3">
        {others && <Button className="min-h-[52px] text-lg" onClick={() => setChoosing(true)}>{t('change_business')}</Button>}
        <Button look={others ? 'plain' : undefined} className="min-h-[52px] text-lg" onClick={() => void queryClient.invalidateQueries({ queryKey: ['me'] })}>{t('try_again')}</Button>
        <Button look="plain" className="min-h-[52px] text-lg" onClick={() => void signOut()}>{t('sign_out')}</Button>
      </div>
    </SignInFrame>
  )
}
