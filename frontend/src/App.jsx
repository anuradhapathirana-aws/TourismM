import { lazy, Suspense } from 'react'
import { Route, Routes } from 'react-router-dom'
import Layout from '@/components/layout/Layout'
import PageLoader from '@/components/ui/PageLoader'

// Route-level code splitting
const Home = lazy(() => import('@/pages/Home'))
const ToursPage = lazy(() => import('@/pages/Tours'))
const TourDetail = lazy(() => import('@/pages/TourDetail'))
const NotFound = lazy(() => import('@/pages/NotFound'))
const Booklet = lazy(() => import('@/pages/Booklet'))

export default function App() {
  return (
    <Routes>
      {/* A guest's private journey booklet: its own slim document layout, no site header/footer */}
      <Route path="booklet/:token" element={<Suspense fallback={<PageLoader />}><Booklet /></Suspense>} />
      <Route element={<Layout />}>
        <Route index element={<Suspense fallback={<PageLoader />}><Home /></Suspense>} />
        <Route path="tours" element={<Suspense fallback={<PageLoader />}><ToursPage /></Suspense>} />
        <Route path="tours/:slug" element={<Suspense fallback={<PageLoader />}><TourDetail /></Suspense>} />
        <Route path="*" element={<Suspense fallback={<PageLoader />}><NotFound /></Suspense>} />
      </Route>
    </Routes>
  )
}
