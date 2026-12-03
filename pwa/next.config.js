/** @type {import('next').NextConfig} */
const nextConfig = {
  reactStrictMode: true,
  output: 'standalone',
  // Shares the optimized covers (and the other cache entries) between the pods through Redis
  cacheHandler: require.resolve('./cache-handler.mjs'),
  images: {
    // Covers barely change: keep the optimized images for 30 days
    minimumCacheTTL: 2592000,
    // Required for the image optimizer to use the cacheHandler above
    customCacheHandler: true,
    remotePatterns: [
      {
        protocol: 'https',
        hostname: 'covers.openlibrary.org',
        port: '',
        pathname: '/b/id/**'
      },
      {
        protocol: 'https',
        hostname: 'www.gutenberg.org',
        port: '',
        pathname: '/cache/epub/**'
      }
    ]
  }
}

module.exports = nextConfig;
