import { NavLink, Navigate, Route, Routes } from 'react-router-dom'
import { ActCreatePage } from './pages/ActCreatePage'
import { ActPage } from './pages/ActPage'
import { ActsPage } from './pages/ActsPage'
import { EstimatePage } from './pages/EstimatePage'
import { WorksPage } from './pages/WorksPage'

export default function App() {
  return (
    <>
      <nav>
        <NavLink to="/estimate">Кошторис</NavLink>
        <NavLink to="/works">Роботи</NavLink>
        <NavLink to="/acts">Акти</NavLink>
      </nav>
      <main>
        <Routes>
          <Route path="/" element={<Navigate to="/estimate" replace />} />
          <Route path="/estimate" element={<EstimatePage />} />
          <Route path="/works" element={<WorksPage />} />
          <Route path="/acts" element={<ActsPage />} />
          <Route path="/acts/new" element={<ActCreatePage />} />
          <Route path="/acts/:id" element={<ActPage />} />
        </Routes>
      </main>
    </>
  )
}
