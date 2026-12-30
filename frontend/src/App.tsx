import { useEffect, useState, type FormEvent } from 'react'
import { BrowserRouter, Link, Navigate, Route, Routes, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import './App.css'
import type { ApiPage, Offer, Product } from './types'

const apiBaseUrl = import.meta.env.VITE_API_BASE_URL ?? '/api'

type HealthResponse = {
  status: 'ok' | 'unavailable'
  checks: {
    database: 'ok' | 'unavailable'
  }
}

async function requestJson<T>(path: string, signal: AbortSignal): Promise<T> {
  const response = await fetch(`${apiBaseUrl}${path}`, {
    headers: { Accept: 'application/json' },
    signal,
  })

  if (!response.ok) {
    let message = `Request failed (${response.status})`
    try {
      const body = await response.json() as { message?: string }
      if (body.message) message = body.message
    } catch {
      // Keep the HTTP status message when the server response is not JSON.
    }
    throw new Error(message)
  }

  return response.json() as Promise<T>
}

function AppShell() {
  return (
    <BrowserRouter>
      <MarketLayout />
    </BrowserRouter>
  )
}

function MarketLayout() {
  const location = useLocation()

  return (
    <div className="app-shell">
      <Header key={location.key} />
      <main>
        <Routes>
          <Route path="/" element={<CatalogPage />} />
          <Route path="/products" element={<CatalogPage />} />
          <Route path="/products/:slug" element={<ProductPage />} />
          <Route path="*" element={<Navigate to="/products" replace />} />
        </Routes>
      </main>
      <footer className="site-footer">A catalog of independent digital game offers.</footer>
    </div>
  )
}

function Header() {
  const [searchParams] = useSearchParams()
  const navigate = useNavigate()
  const [query, setQuery] = useState(searchParams.get('q') ?? '')
  const [databaseStatus, setDatabaseStatus] = useState<'checking' | 'ok' | 'unavailable'>('checking')

  useEffect(() => {
    const controller = new AbortController()

    async function checkHealth() {
      try {
        const response = await fetch(`${apiBaseUrl}/health`, {
          headers: { Accept: 'application/json' },
          signal: controller.signal,
        })
        const health = await response.json() as HealthResponse
        setDatabaseStatus(response.ok && health.checks.database === 'ok' ? 'ok' : 'unavailable')
      } catch (cause) {
        if (cause instanceof Error && cause.name === 'AbortError') return
        setDatabaseStatus('unavailable')
      }
    }

    void checkHealth()
    const intervalId = window.setInterval(checkHealth, 30_000)

    return () => {
      controller.abort()
      window.clearInterval(intervalId)
    }
  }, [])

  function submitSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const next = new URLSearchParams()
    const trimmedQuery = query.trim()
    if (trimmedQuery) next.set('q', trimmedQuery)
    navigate({ pathname: '/products', search: next.toString() ? `?${next.toString()}` : '' })
  }

  return (
    <header className="site-header">
      <Link className="brand" to="/products" aria-label="Game catalog">PLAY<span>MARKET</span></Link>
      <form className="header-search" onSubmit={submitSearch} role="search">
        <label className="visually-hidden" htmlFor="site-search">Search games</label>
        <input
          id="site-search"
          type="search"
          placeholder="Search games and platforms"
          value={query}
          onChange={(event) => setQuery(event.target.value)}
        />
        <button type="submit">Search</button>
      </form>
      <Link className="catalog-link" to="/products">Catalog</Link>
      <span className={`health-indicator health-${databaseStatus}`} role="status" aria-live="polite">
        <span aria-hidden="true">●</span>
        Database {databaseStatus}
      </span>
    </header>
  )
}

function CatalogPage() {
  const [searchParams, setSearchParams] = useSearchParams()
  const [loadState, setLoadState] = useState<{
    key: string
    result: ApiPage<Product> | null
    error: string | null
  }>({ key: '', result: null, error: null })
  const [reloadKey, setReloadKey] = useState(0)
  const queryString = searchParams.toString()
  const requestKey = `${queryString}:${reloadKey}`

  useEffect(() => {
    const controller = new AbortController()

    requestJson<ApiPage<Product>>(`/products${queryString ? `?${queryString}` : ''}`, controller.signal)
      .then((result) => setLoadState({ key: requestKey, result, error: null }))
      .catch((cause: unknown) => {
        if (cause instanceof Error && cause.name === 'AbortError') return
        setLoadState({
          key: requestKey,
          result: null,
          error: cause instanceof Error ? cause.message : 'The catalog could not be loaded.',
        })
      })

    return () => controller.abort()
  }, [queryString, reloadKey, requestKey])

  function updateFilter(name: string, value: string) {
    const next = new URLSearchParams(searchParams)
    if (value) next.set(name, value)
    else next.delete(name)
    next.delete('page')
    setSearchParams(next)
  }

  function goToPage(page: number) {
    const next = new URLSearchParams(searchParams)
    if (page > 1) next.set('page', String(page))
    else next.delete('page')
    setSearchParams(next)
  }

  const loading = loadState.key !== requestKey
  const result = loading ? null : loadState.result
  const error = loading ? null : loadState.error
  const currentPage = result?.meta.current_page ?? Number(searchParams.get('page') ?? 1)
  const lastPage = result?.meta.last_page ?? 1

  return (
    <section className="catalog-page">
      <div className="page-intro">
        <p className="eyebrow">DISCOVER YOUR NEXT GAME</p>
        <h1>Game catalog</h1>
        <p>Compare active offers from independent sellers.</p>
      </div>

      <div className="catalog-layout">
        <aside className="filters" aria-label="Catalog filters">
          <h2>Filters</h2>
          <label>
            Platform
            <input
              value={searchParams.get('platform') ?? ''}
              onChange={(event) => updateFilter('platform', event.target.value)}
              placeholder="Any platform"
            />
          </label>
          <label>
            Region
            <input
              value={searchParams.get('region') ?? ''}
              onChange={(event) => updateFilter('region', event.target.value.toUpperCase())}
              placeholder="Any region"
            />
          </label>
          <div className="price-fields">
            <label>
              Min price
              <input
                type="number"
                min="0"
                step="0.01"
                value={searchParams.get('min_price') ?? ''}
                onChange={(event) => updateFilter('min_price', event.target.value)}
                placeholder="0.00"
              />
            </label>
            <label>
              Max price
              <input
                type="number"
                min="0"
                step="0.01"
                value={searchParams.get('max_price') ?? ''}
                onChange={(event) => updateFilter('max_price', event.target.value)}
                placeholder="Any"
              />
            </label>
          </div>
          <label>
            Sort by
            <select
              value={searchParams.get('sort') ?? ''}
              onChange={(event) => updateFilter('sort', event.target.value)}
            >
              <option value="">Relevance / newest</option>
              <option value="price_asc">Price: low to high</option>
              <option value="price_desc">Price: high to low</option>
              <option value="name">Name</option>
              <option value="newest">Newest</option>
            </select>
          </label>
          <button className="clear-filters" type="button" onClick={() => setSearchParams({})}>Clear filters</button>
        </aside>

        <div className="catalog-results">
          <div className="results-heading">
            <h2>{searchParams.get('q') ? `Results for “${searchParams.get('q')}”` : 'Available games'}</h2>
            {result && <span>{result.meta.total} titles</span>}
          </div>
          {loading && <p className="state-card" role="status">Loading catalog…</p>}
          {!loading && error && (
            <div className="state-card error-state" role="alert">
              <p>We couldn’t load the catalog: {error}</p>
              <button type="button" onClick={() => setReloadKey((key) => key + 1)}>Try again</button>
            </div>
          )}
          {!loading && !error && result?.data.length === 0 && (
            <p className="state-card">No games match these filters. Try changing your search or filters.</p>
          )}
          {!loading && !error && result && result.data.length > 0 && (
            <>
              <div className="product-grid">
                {result.data.map((product) => <ProductCard key={product.id} product={product} />)}
              </div>
              <nav className="pagination" aria-label="Catalog pages">
                <button type="button" disabled={currentPage <= 1} onClick={() => goToPage(currentPage - 1)}>Previous</button>
                <span>Page {currentPage} of {lastPage}</span>
                <button type="button" disabled={currentPage >= lastPage} onClick={() => goToPage(currentPage + 1)}>Next</button>
              </nav>
            </>
          )}
        </div>
      </div>
    </section>
  )
}

function ProductCard({ product }: { product: Product }) {
  return (
    <Link className="product-card" to={`/products/${product.slug}`}>
      <div className="product-art">
        {product.image_url ? <img src={product.image_url} alt="" /> : <span>{product.platform}</span>}
      </div>
      <div className="product-card-body">
        <span className="platform-tag">{product.platform}</span>
        <h3>{product.name}</h3>
        <p>{product.description}</p>
        <div className="card-price">
          <span>From</span>
          <strong>{formatMoney(product.minimum_price_minor, product.currency)}</strong>
        </div>
      </div>
    </Link>
  )
}

function ProductPage() {
  const { slug = '' } = useParams()
  const [loadState, setLoadState] = useState<{
    key: string
    product: Product | null
    error: string | null
  }>({ key: '', product: null, error: null })
  const loading = loadState.key !== slug
  const product = loading ? null : loadState.product
  const error = loading ? null : loadState.error

  useEffect(() => {
    const controller = new AbortController()

    requestJson<{ data: Product }>(`/products/${encodeURIComponent(slug)}`, controller.signal)
      .then((response) => setLoadState({ key: slug, product: response.data, error: null }))
      .catch((cause: unknown) => {
        if (cause instanceof Error && cause.name === 'AbortError') return
        setLoadState({
          key: slug,
          product: null,
          error: cause instanceof Error ? cause.message : 'This product could not be loaded.',
        })
      })

    return () => controller.abort()
  }, [slug])

  if (loading) return <p className="state-card page-state" role="status">Loading product…</p>
  if (error) {
    return (
      <div className="state-card page-state error-state" role="alert">
        <p>We couldn’t load this product: {error}</p>
        <Link to="/products">Back to catalog</Link>
      </div>
    )
  }
  if (!product) return <p className="state-card page-state">This product is not available.</p>

  return (
    <section className="product-page">
      <Link className="back-link" to="/products">← Back to catalog</Link>
      <div className="product-detail">
        <div className="product-detail-art">
          {product.image_url ? <img src={product.image_url} alt="" /> : <span>{product.platform}</span>}
        </div>
        <div className="product-copy">
          <p className="eyebrow">{product.platform}</p>
          <h1>{product.name}</h1>
          <p>{product.description}</p>
        </div>
      </div>
      <section className="offers-section">
        <div className="results-heading">
          <h2>Seller offers</h2>
          <span>{product.offers?.length ?? 0} offers</span>
        </div>
        {product.offers && product.offers.length > 0 ? (
          <div className="offer-list">
            {product.offers.map((offer) => <OfferRow key={offer.id} offer={offer} />)}
          </div>
        ) : (
          <p className="state-card">There are no active offers for this product.</p>
        )}
      </section>
    </section>
  )
}

function OfferRow({ offer }: { offer: Offer }) {
  return (
    <article className="offer-row">
      <div>
        <strong>{offer.seller.name}</strong>
        <span className="offer-region">{offer.region}</span>
      </div>
      <strong className="offer-price">{formatMoney(offer.price_minor, offer.currency)}</strong>
    </article>
  )
}

function formatMoney(priceMinor: number, currency: string): string {
  return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(priceMinor / 100)
}

export default function App() {
  return <AppShell />
}
