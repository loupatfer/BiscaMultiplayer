/**
 * API Client - HTTP client to communicate with Laravel API
 */

const API_BASE_URL = process.env.API_URL || "http://localhost:80/api";
const API_SECRET = process.env.API_SECRET || "websocket-server-secret";

/**
 * Make authenticated request to API
 */
export async function apiRequest(method, path, data = null, token = null) {
  const url = `${API_BASE_URL}${path}`;
  const headers = {
    "Content-Type": "application/json",
    Accept: "application/json",
    "X-WebSocket-Secret": API_SECRET,
  };

  if (token) {
    headers["Authorization"] = `Bearer ${token}`;
  }

  const options = {
    method,
    headers,
  };

  if (data && (method === "POST" || method === "PUT" || method === "PATCH")) {
    options.body = JSON.stringify(data);
  }

  try {
    const response = await fetch(url, options);
    const json = await response.json();

    if (!response.ok) {
      return {
        error: json.error || json.message || "API error",
        status: response.status,
      };
    }

    return { data: json };
  } catch (error) {
    console.error("API request error:", error);
    return { error: "Failed to communicate with API" };
  }
}

/**
 * Finalize a game in the database
 */
export async function finalizeGame(gameId, result) {
  return apiRequest("POST", `/games/${gameId}/finalize`, {
    winner_user_id: result.winner ? result[`player${result.winner}_id`] : null,
    loser_user_id: result.loser ? result[`player${result.loser}_id`] : null,
    player1_points: result.player1_points,
    player2_points: result.player2_points,
    is_draw: result.isDraw || false,
    is_forfeit: result.forfeit || false,
    total_time: result.total_time || null,
  });
}

/**
 * Finalize a match in the database
 */
export async function finalizeMatch(matchId, result) {
  return apiRequest("POST", `/matches/${matchId}/finalize`, {
    winner_user_id: result.winner_user_id,
    loser_user_id: result.loser_user_id,
    player1_marks: result.player1_marks,
    player2_marks: result.player2_marks,
    player1_points: result.player1_points,
    player2_points: result.player2_points,
    total_time: result.total_time || null,
    is_forfeit: result.is_forfeit || false,
  });
}

/**
 * Verify user token with API
 */
export async function verifyToken(token) {
  const result = await apiRequest("GET", "/users/me", null, token);
  if (result.error) {
    return null;
  }
  return result.data;
}

export { API_BASE_URL };
