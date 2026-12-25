import { Button, Notice, useLanguage } from '@iyanext/ui'
import { queryClient, signOut } from '../session'
import { SignInFrame } from './sign-in/SignInFrame'

export function Blocked({ message }: { message: string }) {
  const { t } = useLanguage()
  return (
    <SignInFrame title={t('cannot_open')}>
      <Notice tone="bad">{message}</Notice>
      <div className="mt-6 grid gap-3">
        <Button className="min-h-[52px] text-lg" onClick={() => void queryClient.invalidateQueries({ queryKey: ['me'] })}>{t('try_again')}</Button>
        <Button look="plain" className="min-h-[52px] text-lg" onClick={() => void signOut()}>{t('sign_out')}</Button>
      </div>
    </SignInFrame>
  )
}
