import { useLanguage } from '@iyanext/ui'
import { Blocks, ChartColumn, Check, Package, ReceiptIndianRupee, Users } from 'lucide-react'

const HIGHLIGHTS = ['billing', 'inventory', 'gst', 'industries', 'analytics', 'users'] as const
const CARDS = [
  ['industries', Blocks, 'bg-[#fdecef] text-[#c2334f]'],
  ['gst', ReceiptIndianRupee, 'bg-carbon-wash text-carbon'],
  ['inventory', Package, 'bg-[#e3f6ed] text-[#0b7a54]'],
  ['users', Users, 'bg-[#efeafd] text-[#6240cf]'],
  ['reports', ChartColumn, 'bg-[#fff2dc] text-[#a35c00]'],
] as const
const NOTHING = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=='

/** The words between stars are the ones in blue. */
export function Headline({ className }: { className: string }) {
  const { t } = useLanguage()
  return <p className={`whitespace-pre-line font-bold text-[#14264b] ${className}`}>{t('showcase_headline').split('*').map((part, i) => (i % 2 ? <span key={part} className="text-carbon">{part}</span> : part))}</p>
}

/** What the product is, beside the form. A phone shows only the headline, and does not download the picture. */
export function Showcase() {
  const { t } = useLanguage()
  return (
    <section aria-label={t('about_product')} className="sign-in-arrive flex min-w-0 flex-col gap-5 lg:gap-6">
      <div className="grid items-center gap-x-8 md:max-lg:grid-cols-[1fr_1fr] lg:min-h-0 lg:flex-1 lg:grid-rows-[auto_minmax(0,1fr)]">
        <div>
          <Headline className="text-[1.6rem] leading-[1.15] md:text-4xl lg:text-[clamp(2.5rem,4.1vw,4.2rem)] lg:short:text-[2.6rem] lg:leading-[1.08] [:lang(ta)_&]:text-[1.35rem] [:lang(ta)_&]:leading-[1.35] md:[:lang(ta)_&]:text-[1.6rem] lg:[:lang(ta)_&]:text-[clamp(2rem,2.9vw,3rem)] lg:short:[:lang(ta)_&]:text-[1.9rem]" />
          <p className="mt-3 max-w-[42rem] text-lg max-md:hidden">{t('showcase_about')}</p>
          <ul className="mt-4 grid max-w-[40rem] grid-cols-2 gap-x-5 gap-y-1.5 font-medium max-md:hidden xl:grid-cols-3">
            {HIGHLIGHTS.map((key) => <li key={key} className="flex items-start gap-2"><Check size={18} strokeWidth={2.75} aria-hidden className="mt-0.5 shrink-0 text-carbon" />{t(`highlight_${key}`)}</li>)}
          </ul>
        </div>
        <div className="relative max-md:hidden lg:mt-4 lg:h-full lg:min-h-60 lg:short:min-h-44">
          <svg viewBox="0 0 700 400" aria-hidden className="absolute inset-0 size-full"><path d="M96 262c-52-52-16-150 72-150 34 0 52 10 78-14C300 48 392 8 474 40c56 22 74 62 124 82 74 30 92 122 22 150-60 24-180 30-290 30S138 304 96 262Z" fill="#dbe8ff" /><path d="M300 86c56-60 170-70 226 4 40 54 28 150-30 196H270c-46-52-32-140 30-200Z" fill="#3b82f6" opacity=".22" /></svg>
          <picture>
            <source media="(max-width: 767px)" srcSet={NOTHING} />
            <img src="/brand/billing-desk.webp" srcSet="/brand/billing-desk-small.webp 800w, /brand/billing-desk.webp 1500w" sizes="(min-width: 1024px) 48vw, 45vw" width={1500} height={806} alt="" fetchPriority="high"
              className="sign-in-float relative h-auto w-full lg:absolute lg:inset-0 lg:h-full lg:object-contain" />
          </picture>
        </div>
      </div>
      <ul className="grid grid-cols-5 gap-3 max-md:hidden lg:max-xl:gap-2">
        {CARDS.map(([key, Drawing, look]) => (
          <li key={key} className="flex flex-col items-center gap-2 rounded-[14px] border border-rule bg-white px-1.5 py-3 text-center font-semibold leading-tight lg:max-xl:[:lang(ta)_&]:text-[0.82rem] lg:max-xl:[:lang(ta)_&]:[font-stretch:80%] transition duration-200 hover:-translate-y-0.5 hover:border-carbon/40">
            <span className={`grid size-10 place-items-center rounded-[10px] ${look}`}><Drawing size={22} strokeWidth={2} aria-hidden /></span>{t(`feature_${key}`)}
          </li>
        ))}
      </ul>
    </section>
  )
}
